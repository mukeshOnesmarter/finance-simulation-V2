<?php

namespace App\Notifications;

use App\Models\Course;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;

class CourseDeployedToFaculty extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Course $course,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return $this->payload();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->payload();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $course = $this->course->loadMissing(['institution', 'scenario']);

        return (new MailMessage)
            ->subject('Your FLEXEE course has been deployed')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('Your FLEXEE course has been deployed to faculty.')
            ->line('Course: '.$course->name)
            ->line('Institution: '.($course->institution?->name ?? 'Unknown institution'))
            ->line('Scenario: '.($course->scenario?->name ?? 'Unknown scenario'))
            ->line('Session code: '.$course->session_code)
            ->line('Join code: '.$course->join_code)
            ->line('In the next workflow phase, faculty will invite students and form firms.')
            ->action('Open Faculty Courses', $this->targetUrl());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $course = $this->course->loadMissing(['institution', 'scenario']);

        return [
            'course_id' => $course->id,
            'course_name' => $course->name,
            'institution' => $course->institution?->name,
            'scenario' => $course->scenario?->name,
            'session_code' => $course->session_code,
            'join_code' => $course->join_code,
            'message' => $this->message(),
            'target_url' => $this->targetUrl(),
        ];
    }

    private function message(): string
    {
        return "Your FLEXEE course {$this->course->name} has been deployed.";
    }

    private function targetUrl(): string
    {
        if (Route::has('faculty.courses.index')) {
            return route('faculty.courses.index');
        }

        // Phase 3 will wire this to route('faculty.courses.index') when faculty course UI exists.
        return url('/faculty/courses');
    }
}


