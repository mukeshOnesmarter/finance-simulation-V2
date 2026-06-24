<?php

namespace App\Notifications;

use App\Models\Course;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CourseDeployedToStudents extends Notification implements ShouldQueue
{
    use Queueable;

    public readonly string $facultyName;

    /** @var array<int, string> */
    public readonly array $teamMemberNames;

    public function __construct(
        public readonly Course $course,
        public readonly Firm $firm,
        public readonly string $batchId,
        ?User $faculty = null,
    ) {
        $this->facultyName = $faculty?->name ?? 'Your faculty team';
        $this->teamMemberNames = $this->activeTeamMemberNames();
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
        $teamMembers = $this->teamMemberNames === []
            ? 'No active team members are listed yet.'
            : implode(', ', $this->teamMemberNames);

        return (new MailMessage)
            ->subject('Your FLEXEE course is ready')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('Your FLEXEE course is ready for students.')
            ->line('Institution: '.($course->institution?->name ?? 'Unknown institution'))
            ->line('Course: '.$course->name)
            ->line('Faculty: '.$this->facultyName)
            ->line('Firm: '.$this->firm->name)
            ->line('Team members: '.$teamMembers)
            ->line('Dashboard: '.$this->studentDashboardUrl())
            ->action('Open Student Dashboard', $this->studentDashboardUrl());
    }

    public function studentDashboardUrl(): string
    {
        $course = $this->course->loadMissing('scenario.product');
        $subdomain = $course->scenario?->product?->subdomain ?? 'www';
        $baseDomain = config('flexee.invitation_base_domain', 'flexee.test');
        $scheme = config('flexee.invitation_scheme', 'http');

        return "{$scheme}://{$subdomain}.{$baseDomain}/student/dashboard";
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'course_id' => $this->course->id,
            'course_name' => $this->course->name,
            'firm_id' => $this->firm->id,
            'firm_name' => $this->firm->name,
            'message' => $this->message(),
            'target_url' => $this->studentDashboardUrl(),
            'batch_id' => $this->batchId,
        ];
    }

    private function message(): string
    {
        return "Your FLEXEE course {$this->course->name} is ready.";
    }

    /**
     * @return array<int, string>
     */
    private function activeTeamMemberNames(): array
    {
        if ($this->firm->relationLoaded('teamMembers')) {
            return $this->firm->teamMembers
                ->filter(fn ($teamMember): bool => $teamMember->active && $teamMember->removed_at === null)
                ->map(fn ($teamMember): ?string => $teamMember->relationLoaded('user') ? $teamMember->user?->name : null)
                ->filter()
                ->values()
                ->all();
        }

        return $this->firm
            ->teamMembers()
            ->with('user')
            ->where('active', true)
            ->whereNull('removed_at')
            ->get()
            ->map(fn ($teamMember): ?string => $teamMember->user?->name)
            ->filter()
            ->values()
            ->all();
    }
}
