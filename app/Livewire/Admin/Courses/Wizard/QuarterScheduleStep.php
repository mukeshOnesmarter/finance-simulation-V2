<?php

namespace App\Livewire\Admin\Courses\Wizard;

use App\Enums\CourseState;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Support\CourseWizard\CourseWizardNavigator;
use App\Support\CourseWizard\CourseWizardStateChecker;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class QuarterScheduleStep extends Component
{
    public Course $course;

    /**
     * @var array<int, array{quarter_number: int, start_date: string|null, end_date: string|null, decision_deadline_at: string|null, certification_deadline_at: string|null}>
     */
    public array $quarters = [];

    public function mount(Course $course): mixed
    {
        $this->course = $course;

        if (app(CourseWizardStateChecker::class)->shouldExitWizard($this->course)) {
            return $this->redirect(app(CourseWizardNavigator::class)->fallbackRoute(), navigate: false);
        }

        if (! in_array($this->course->state, [CourseState::CREATED, CourseState::QUARTERS_CONFIGURED], true)) {
            return $this->redirectRoute('admin.courses.wizard.decisions', ['course' => $this->course], navigate: false);
        }

        $this->quarters = $this->initialQuarterRows();

        return null;
    }

    public function save()
    {
        $data = $this->validate();

        foreach ($data['quarters'] as $quarter) {
            CourseQuarter::query()->updateOrCreate(
                [
                    'course_id' => $this->course->id,
                    'quarter_number' => $quarter['quarter_number'],
                ],
                [
                    'start_date' => $quarter['start_date'],
                    'end_date' => $quarter['end_date'],
                    'decision_deadline_at' => $quarter['decision_deadline_at'],
                    'certification_deadline_at' => $quarter['certification_deadline_at'],
                ]
            );
        }

        if ($this->course->refresh()->state === CourseState::CREATED) {
            $this->course->advanceToQuartersConfigured(auth()->user(), 'Quarter schedule configured');
        }

        return $this->redirectRoute('admin.courses.wizard.decisions', ['course' => $this->course], navigate: false);
    }

    public function render()
    {
        return view('livewire.admin.courses.wizard.quarter-schedule-step');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'quarters' => ['required', 'array', 'size:'.$this->course->num_quarters],
        ];

        foreach (range(0, $this->course->num_quarters - 1) as $index) {
            $quarterNumber = $index + 1;
            $rules["quarters.{$index}.quarter_number"] = ['required', 'integer', 'in:'.$quarterNumber];
            $rules["quarters.{$index}.start_date"] = ['required', 'date'];
            $rules["quarters.{$index}.end_date"] = ['required', 'date', 'after_or_equal:quarters.'.$index.'.start_date'];
            $rules["quarters.{$index}.decision_deadline_at"] = ['required', 'date'];
            $rules["quarters.{$index}.certification_deadline_at"] = ['required', 'date', 'after_or_equal:quarters.'.$index.'.decision_deadline_at'];
        }

        return $rules;
    }

    /**
     * @return array<int, array{quarter_number: int, start_date: string|null, end_date: string|null, decision_deadline_at: string|null, certification_deadline_at: string|null}>
     */
    private function initialQuarterRows(): array
    {
        $existing = $this->course->quarters()->orderBy('quarter_number')->get()->keyBy('quarter_number');
        $defaults = $this->defaultQuarterRows();

        return array_map(function (array $default) use ($existing): array {
            $quarter = $existing->get($default['quarter_number']);

            if ($quarter === null) {
                return $default;
            }

            return [
                'quarter_number' => $quarter->quarter_number,
                'start_date' => $quarter->start_date?->format('Y-m-d'),
                'end_date' => $quarter->end_date?->format('Y-m-d'),
                'decision_deadline_at' => $quarter->decision_deadline_at?->format('Y-m-d\TH:i'),
                'certification_deadline_at' => $quarter->certification_deadline_at?->format('Y-m-d\TH:i'),
            ];
        }, $defaults);
    }

    /**
     * @return array<int, array{quarter_number: int, start_date: string|null, end_date: string|null, decision_deadline_at: string|null, certification_deadline_at: string|null}>
     */
    private function defaultQuarterRows(): array
    {
        if ($this->course->start_date !== null && $this->course->end_date !== null) {
            return $this->spreadBetweenCourseDates();
        }

        if ($this->course->start_date !== null && $this->course->days_per_quarter !== null) {
            return $this->sequentialFromStartDate();
        }

        return array_map(fn (int $quarterNumber): array => $this->blankQuarterRow($quarterNumber), range(1, $this->course->num_quarters));
    }

    /**
     * @return array<int, array{quarter_number: int, start_date: string|null, end_date: string|null, decision_deadline_at: string|null, certification_deadline_at: string|null}>
     */
    private function spreadBetweenCourseDates(): array
    {
        $start = CarbonImmutable::parse($this->course->start_date);
        $end = CarbonImmutable::parse($this->course->end_date);
        $totalDays = max(1, $start->diffInDays($end) + 1);
        $baseLength = intdiv($totalDays, $this->course->num_quarters);
        $remainder = $totalDays % $this->course->num_quarters;
        $cursor = $start;
        $rows = [];

        foreach (range(1, $this->course->num_quarters) as $quarterNumber) {
            $length = max(1, $baseLength + ($quarterNumber <= $remainder ? 1 : 0));
            $quarterStart = $cursor;
            $quarterEnd = $quarterNumber === $this->course->num_quarters ? $end : $quarterStart->addDays($length - 1);
            $rows[] = $this->dateRow($quarterNumber, $quarterStart, $quarterEnd);
            $cursor = $quarterEnd->addDay();
        }

        return $rows;
    }

    /**
     * @return array<int, array{quarter_number: int, start_date: string|null, end_date: string|null, decision_deadline_at: string|null, certification_deadline_at: string|null}>
     */
    private function sequentialFromStartDate(): array
    {
        $cursor = CarbonImmutable::parse($this->course->start_date);
        $days = max(1, (int) $this->course->days_per_quarter);
        $rows = [];

        foreach (range(1, $this->course->num_quarters) as $quarterNumber) {
            $quarterStart = $cursor;
            $quarterEnd = $quarterStart->addDays($days - 1);
            $rows[] = $this->dateRow($quarterNumber, $quarterStart, $quarterEnd);
            $cursor = $quarterEnd->addDay();
        }

        return $rows;
    }

    /**
     * @return array{quarter_number: int, start_date: string, end_date: string, decision_deadline_at: string, certification_deadline_at: string}
     */
    private function dateRow(int $quarterNumber, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return [
            'quarter_number' => $quarterNumber,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'decision_deadline_at' => $end->setTime(17, 0)->format('Y-m-d\TH:i'),
            'certification_deadline_at' => $end->setTime(23, 59)->format('Y-m-d\TH:i'),
        ];
    }

    /**
     * @return array{quarter_number: int, start_date: null, end_date: null, decision_deadline_at: null, certification_deadline_at: null}
     */
    private function blankQuarterRow(int $quarterNumber): array
    {
        return [
            'quarter_number' => $quarterNumber,
            'start_date' => null,
            'end_date' => null,
            'decision_deadline_at' => null,
            'certification_deadline_at' => null,
        ];
    }
}
