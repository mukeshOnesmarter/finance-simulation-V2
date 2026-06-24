<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\User;

class CoursePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isPlatformCourseManager($user)
            || $user->can(PermissionName::FACULTY_COURSES_VIEW->value)
            || $user->can(PermissionName::STUDENT_COURSE_VIEW->value);
    }

    public function view(User $user, Course $course): bool
    {
        return $this->isPlatformCourseManager($user)
            || $this->isAssignedFaculty($user, $course)
            || $this->isEnrolledStudent($user, $course);
    }

    public function create(User $user): bool
    {
        return $this->isSuperAdmin($user)
            || $user->can(PermissionName::PLATFORM_MANAGE->value)
            || $user->can(PermissionName::COURSES_CREATE->value)
            || $user->can(PermissionName::COURSES_MANAGE->value);
    }

    public function update(User $user, Course $course): bool
    {
        return $this->manage($user, $course);
    }

    public function delete(User $user, Course $course): bool
    {
        return $this->manage($user, $course);
    }

    public function manage(User $user, Course $course): bool
    {
        return $this->isPlatformCourseManager($user);
    }

    private function isPlatformCourseManager(User $user): bool
    {
        return $this->isSuperAdmin($user)
            || $user->can(PermissionName::PLATFORM_MANAGE->value)
            || $user->can(PermissionName::COURSES_MANAGE->value);
    }

    private function isSuperAdmin(User $user): bool
    {
        return $user->hasRole(RoleName::SUPER_ADMIN->value);
    }

    private function isAssignedFaculty(User $user, Course $course): bool
    {
        return $user->can(PermissionName::FACULTY_COURSES_VIEW->value)
            && $course->faculty()->whereKey($user->getKey())->exists();
    }

    private function isEnrolledStudent(User $user, Course $course): bool
    {
        return $user->can(PermissionName::STUDENT_COURSE_VIEW->value)
            && $course->enrollments()->where('user_id', $user->getKey())->exists();
    }
}
