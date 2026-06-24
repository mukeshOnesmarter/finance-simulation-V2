<?php

namespace App\Events;

use App\Models\Course;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CourseDeployedToFacultyBroadcast implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Course $course,
        public readonly User $facultyUser,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('users.'.$this->facultyUser->id);
    }

    /**
     * @return array<string, string>
     */
    public function broadcastWith(): array
    {
        return [
            'course_id' => (string) $this->course->id,
            'faculty_user_id' => (string) $this->facultyUser->id,
            'message' => $this->message(),
        ];
    }

    public function broadcastAs(): string
    {
        return 'course.deployed_to_faculty';
    }

    private function message(): string
    {
        return "Your FLEXEE course {$this->course->name} has been deployed.";
    }
}
