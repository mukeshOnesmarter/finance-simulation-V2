<?php

namespace App\Http\Controllers;

use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\Enrollment;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class InvitationRegistrationController extends Controller
{
    public function create(string $token): View
    {
        $invitation = $this->validInvitation($token);

        if ($invitation === null) {
            return view('invitations.invalid');
        }

        return view('invitations.register', [
            'invitation' => $invitation,
            'course' => $invitation->course,
            'institution' => $invitation->course?->institution,
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse|View
    {
        $invitation = $this->validInvitation($token);

        if ($invitation === null) {
            return view('invitations.invalid');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        if (User::query()->where('email', $invitation->email)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'A FLEXEE account already exists for this invitation email. Account linking will be available in a later phase.',
            ]);
        }

        $user = DB::transaction(function () use ($invitation, $validated): User {
            $user = new User([
                'name' => $validated['name'],
                'email' => $invitation->email,
                'password' => Hash::make($validated['password']),
            ]);
            $user->email_verified_at = now();
            $user->save();
            $user->assignRole(RoleName::STUDENT->value);

            $enrollment = Enrollment::query()
                ->where('invitation_id', $invitation->id)
                ->lockForUpdate()
                ->first();

            if ($enrollment === null || $enrollment->user_id !== null || $enrollment->state !== EnrollmentState::INVITED) {
                throw ValidationException::withMessages([
                    'email' => 'This invitation is not ready for registration. Please contact your faculty member.',
                ]);
            }

            // Enrollment is intentionally INVITED with user_id null until this invitation registration flow links it.
            $enrollment->user_id = $user->id;
            $enrollment->save();
            $enrollment->markEnrolled($user, 'Student registered from invitation');

            $invitation->forceFill(['used_at' => now()])->save();

            activity('invitation_registration')
                ->performedOn($invitation)
                ->causedBy($user)
                ->withProperties([
                    'course_id' => $invitation->course_id,
                    'email' => $invitation->email,
                    'enrollment_id' => $enrollment->id,
                ])
                ->log('student registered');

            return $user;
        });

        Auth::login($user);

        return redirect()->route('student.holding');
    }

    private function validInvitation(string $token): ?Invitation
    {
        $invitation = Invitation::query()
            ->where('token', $token)
            ->with(['course.institution', 'course.scenario.product'])
            ->first();

        if ($invitation === null) {
            return null;
        }

        if ($invitation->used_at !== null || $invitation->superseded_at !== null || $invitation->expires_at->isPast()) {
            return null;
        }

        return $invitation;
    }
}
