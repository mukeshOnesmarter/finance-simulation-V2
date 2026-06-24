<?php

namespace App\Services\Faculty;

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Mail\StudentInvitation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class StudentInvitationCsvImporter
{
    public const MAX_ROWS = 500;

    /**
     * @return array{created:int, skipped:int, errors:int, messages:array<int, array{type:string, row_number:int|null, message:string, email?:string}>, rows:array<int, array{row_number:int, email:string, name:string|null}>}
     */
    public function parse(string $contents): array
    {
        $result = $this->emptyResult();
        $lines = preg_split('/\r\n|\n|\r/', $contents) ?: [];

        if ($lines === [] || trim($contents) === '') {
            $result['errors']++;
            $result['messages'][] = $this->message('error', null, 'CSV file is empty.');

            return $result;
        }

        $headerLine = array_shift($lines);
        $headers = array_map(
            fn (string $header): string => Str::lower(trim($header)),
            str_getcsv((string) $headerLine),
        );

        $emailIndex = array_search('email', $headers, true);
        $nameIndex = array_search('name', $headers, true);

        if ($emailIndex === false) {
            $result['errors']++;
            $result['messages'][] = $this->message('error', null, 'CSV must include an email column.');

            return $result;
        }

        $dataRowCount = 0;
        $seenEmails = [];

        foreach ($lines as $offset => $line) {
            $rowNumber = $offset + 2;

            if (trim((string) $line) === '') {
                continue;
            }

            $dataRowCount++;

            if ($dataRowCount > self::MAX_ROWS) {
                $result['errors']++;
                $result['messages'][] = $this->message('error', null, 'CSV upload is limited to 500 rows.');

                return $result;
            }

            $columns = str_getcsv((string) $line);
            $email = Str::lower(trim((string) ($columns[$emailIndex] ?? '')));
            $name = $nameIndex === false ? null : trim((string) ($columns[$nameIndex] ?? ''));
            $name = $name === '' ? null : $name;

            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $result['errors']++;
                $result['messages'][] = $this->message('error', $rowNumber, 'Invalid email address.', $email);

                continue;
            }

            if (isset($seenEmails[$email])) {
                $result['skipped']++;
                $result['messages'][] = $this->message('warning', $rowNumber, 'Duplicate email in CSV skipped.', $email);

                continue;
            }

            $seenEmails[$email] = true;
            $result['rows'][] = [
                'row_number' => $rowNumber,
                'email' => $email,
                'name' => $name,
            ];
        }

        return $result;
    }

    /**
     * @return array{created:int, skipped:int, errors:int, messages:array<int, array{type:string, row_number:int|null, message:string, email?:string}>, rows:array<int, array{row_number:int, email:string, name:string|null}>}
     */
    public function import(Course $course, User $faculty, string $contents): array
    {
        $result = $this->parse($contents);

        if ($this->hasImportLevelError($result)) {
            unset($result['rows']);

            return $result;
        }

        $batchId = (string) Str::uuid();

        foreach ($result['rows'] as $row) {
            $activeDuplicateExists = $course->invitations()
                ->whereRaw('lower(email) = ?', [$row['email']])
                ->active()
                ->exists();

            if ($activeDuplicateExists) {
                $result['skipped']++;
                $result['messages'][] = $this->message('warning', $row['row_number'], 'Active invitation already exists for this email; row skipped.', $row['email']);

                continue;
            }

            DB::transaction(function () use ($course, $faculty, $row, $batchId): void {
                $invitation = Invitation::query()->create([
                    'course_id' => $course->id,
                    'email' => $row['email'],
                    'token' => Str::random(40),
                    'expires_at' => now()->addDays(7),
                    'sent_at' => now(),
                    'sent_by_faculty_id' => $faculty->id,
                ]);

                // Enrollment is intentionally created in INVITED state with user_id null and linked to this invitation for registration.
                Enrollment::query()->create([
                    'course_id' => $course->id,
                    'user_id' => null,
                    'invitation_id' => $invitation->id,
                    'state' => EnrollmentState::INVITED,
                    'invited_at' => now(),
                    'invited_by_faculty_id' => $faculty->id,
                ]);

                activity('invitation')
                    ->performedOn($invitation)
                    ->causedBy($faculty)
                    ->withProperties([
                        'course_id' => $course->id,
                        'email' => $row['email'],
                        'source' => 'bulk_csv',
                        'row_number' => $row['row_number'],
                        'batch_id' => $batchId,
                    ])
                    ->log('invitation sent');

                Mail::to($row['email'])->queue((new StudentInvitation($invitation))->afterCommit());
            });

            $result['created']++;
            $result['messages'][] = $this->message('success', $row['row_number'], 'Invitation created.', $row['email']);
        }

        if ($result['created'] > 0 && $course->state === CourseState::DEPLOYED_TO_FACULTY) {
            $course->advanceToFacultyStudentsInvited($faculty, "Bulk invitation import: {$result['created']} students invited");
        }

        unset($result['rows']);

        return $result;
    }

    /**
     * @param array{messages:array<int, array{type:string, row_number:int|null, message:string, email?:string}>} $result
     */
    private function hasImportLevelError(array $result): bool
    {
        foreach ($result['messages'] as $message) {
            if ($message['type'] === 'error' && $message['row_number'] === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{created:int, skipped:int, errors:int, messages:array<int, array{type:string, row_number:int|null, message:string, email?:string}>, rows:array<int, array{row_number:int, email:string, name:string|null}>}
     */
    private function emptyResult(): array
    {
        return [
            'created' => 0,
            'skipped' => 0,
            'errors' => 0,
            'messages' => [],
            'rows' => [],
        ];
    }

    /**
     * @return array{type:string, row_number:int|null, message:string, email?:string}
     */
    private function message(string $type, ?int $rowNumber, string $message, ?string $email = null): array
    {
        $payload = [
            'type' => $type,
            'row_number' => $rowNumber,
            'message' => $message,
        ];

        if ($email !== null && $email !== '') {
            $payload['email'] = $email;
        }

        return $payload;
    }
}
