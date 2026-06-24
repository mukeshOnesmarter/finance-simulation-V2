<?php

namespace App\Notifications;

use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuarterOpenedForStudents extends Notification implements ShouldQueue
{
    use Queueable;

    public readonly string $facultyName;

    public function __construct(
        public readonly Course $course,
        public readonly CourseQuarter $quarter,
        public readonly string $batchId,
        ?User $faculty = null,
    ) {
        $this->facultyName = $faculty?->name ?? 'Your faculty team';
    }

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
        $course = $this->course->loadMissing(['institution', 'scenario.product']);

        return (new MailMessage)
            ->subject("Quarter {$this->quarter->quarter_number} is now open for decisions in {$course->name}")
            ->greeting('Hello '.$notifiable->name.',')
            ->line('A new FLEXEE course quarter is open for decisions.')
            ->line('Institution: '.($course->institution?->name ?? 'Unknown institution'))
            ->line('Course: '.$course->name)
            ->line('Quarter: '.$this->quarter->quarter_number)
            ->line('Faculty: '.$this->facultyName)
            ->line('Next step: log in and complete the enabled decisions for this quarter.')
            ->line('Decision workspace: '.$this->decisionWorkspaceUrl())
            ->action('Open Decision Workspace', $this->decisionWorkspaceUrl());
    }

    public function decisionWorkspaceUrl(): string
    {
        $course = $this->course->loadMissing('scenario.product');
        $subdomain = $course->scenario?->product?->subdomain ?? 'www';
        $baseDomain = config('flexee.invitation_base_domain', 'flexee.test');
        $scheme = config('flexee.invitation_scheme', 'http');

        return "{$scheme}://{$subdomain}.{$baseDomain}/student/courses/{$course->id}/quarters/{$this->quarter->id}/decisions";
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'course_id' => $this->course->id,
            'quarter_id' => $this->quarter->id,
            'quarter_number' => $this->quarter->quarter_number,
            'message' => $this->message(),
            'target_url' => $this->decisionWorkspaceUrl(),
            'batch_id' => $this->batchId,
        ];
    }

    private function message(): string
    {
        return "Quarter {$this->quarter->quarter_number} is now open for decisions in {$this->course->name}.";
    }
}