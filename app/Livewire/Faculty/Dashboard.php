<?php

namespace App\Livewire\Faculty;

use App\Models\Course;
use App\Support\Faculty\FacultyCourseActionResolver;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

#[Layout('layouts.faculty')]
class Dashboard extends Component
{
    public function markNotificationAsRead(string $notificationId): void
    {
        $notification = Auth::user()
            ->unreadNotifications()
            ->whereKey($notificationId)
            ->first();

        if ($notification instanceof DatabaseNotification) {
            $notification->markAsRead();
        }
    }

    public function render(FacultyCourseActionResolver $actionResolver)
    {
        $user = Auth::user();
        $assignedCourseIds = $user->facultyCourses()->pluck('courses.id');

        $assignedCourses = Course::query()
            ->with(['institution', 'scenario'])
            ->whereIn('id', $assignedCourseIds)
            ->latest('created_at')
            ->get();

        return view('livewire.faculty.dashboard', [
            'assignedCoursesCount' => $assignedCourseIds->count(),
            'recentNotifications' => $user->unreadNotifications()
                ->latest()
                ->take(5)
                ->get(),
            'pendingActionCourses' => $assignedCourses
                ->map(fn (Course $course) => [
                    'course' => $course,
                    'action' => $actionResolver->resolve($course->state, ['course' => $course->id]),
                ])
                ->filter(fn (array $item) => $item['action']->isActionable)
                ->values(),
            'recentActivities' => Activity::query()
                ->where('subject_type', Course::class)
                ->whereIn('subject_id', $assignedCourseIds)
                ->with('causer')
                ->latest('created_at')
                ->take(10)
                ->get(),
        ]);
    }
}
