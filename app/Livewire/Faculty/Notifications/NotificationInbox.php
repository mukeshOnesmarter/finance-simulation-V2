<?php

namespace App\Livewire\Faculty\Notifications;

use App\Models\Course;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.faculty')]
class NotificationInbox extends Component
{
    use WithPagination;

    public ?string $expandedNotificationId = null;

    public function toggleDetails(string $notificationId): void
    {
        $this->expandedNotificationId = $this->expandedNotificationId === $notificationId
            ? null
            : $notificationId;
    }

    public function markAsRead(string $notificationId): void
    {
        $notification = Auth::user()
            ->notifications()
            ->whereKey($notificationId)
            ->first();

        if ($notification instanceof DatabaseNotification) {
            $notification->markAsRead();
        }
    }

    public function markAllAsRead(): void
    {
        Auth::user()
            ->unreadNotifications()
            ->get()
            ->markAsRead();
    }

    public function render()
    {
        $user = Auth::user();
        $notifications = $user->notifications()
            ->latest()
            ->paginate(25);

        $courseIds = $notifications
            ->getCollection()
            ->pluck('data.course_id')
            ->filter()
            ->unique()
            ->all();

        $courses = Course::query()
            ->whereIn('id', $courseIds)
            ->with(['institution', 'scenario'])
            ->get()
            ->keyBy('id');

        return view('livewire.faculty.notifications.notification-inbox', [
            'notifications' => $notifications,
            'courses' => $courses,
        ]);
    }
}

