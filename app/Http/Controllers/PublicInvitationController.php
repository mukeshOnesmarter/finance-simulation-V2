<?php

namespace App\Http\Controllers;

use App\Models\Invitation;
use Illuminate\Contracts\View\View;

class PublicInvitationController extends Controller
{
    public function show(string $token): View
    {
        $invitation = Invitation::query()
            ->where('token', $token)
            ->with(['course.institution', 'course.scenario.product'])
            ->first();

        if (! $this->isValidInvitation($invitation)) {
            return view('invitations.invalid');
        }

        return view('invitations.show', [
            'invitation' => $invitation,
            'course' => $invitation->course,
            'institution' => $invitation->course?->institution,
            'registrationUrl' => route('invitations.register', $token),
        ]);
    }

    private function isValidInvitation(?Invitation $invitation): bool
    {
        if ($invitation === null) {
            return false;
        }

        return $invitation->used_at === null
            && $invitation->superseded_at === null
            && $invitation->expires_at->isFuture();
    }
}
