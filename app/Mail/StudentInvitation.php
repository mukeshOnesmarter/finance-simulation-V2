<?php

namespace App\Mail;

use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StudentInvitation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Invitation $invitation,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "You're invited to join a FLEXEE course",
        );
    }

    public function content(): Content
    {
        $invitation = $this->invitation->loadMissing([
            'course.institution',
            'course.scenario.product',
            'sentByFaculty',
        ]);

        return new Content(
            markdown: 'emails.student-invitation',
            with: [
                'invitation' => $invitation,
                'course' => $invitation->course,
                'institution' => $invitation->course?->institution,
                'facultySender' => $invitation->sentByFaculty,
                'magicLinkUrl' => $invitation->generateMagicLinkUrl(),
            ],
        );
    }
}
