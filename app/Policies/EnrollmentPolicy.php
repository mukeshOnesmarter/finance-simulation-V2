<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;

class EnrollmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isPlatformCourseManager($user)
            || $user->can(PermissionName::FACULTY_COURSES_MANAGE_STUDENTS->value)
            || $user->can(PermissionName::STUDENT_COURSE_VIEW->value);
    }

    public function view(User $user, Enrollment $enrollment): bool
    {
        return $this->isPlatformCourseManager($user)
            || $this->isAssignedFacultyWithStudentManagement($user, $enrollment->course)
            || $this->isEnrollmentOwner($user, $enrollment);
    }

    public function create(User $user, Course $course): bool
    {
        return $this->isPlatformCourseManager($user)
            || $this->isAssignedFacultyWithStudentManagement($user, $course);
    }

    public function update(User $user, Enrollment $enrollment): bool
    {
        return $this->manage($user, $enrollment);
    }

    public function delete(User $user, Enrollment $enrollment): bool
    {
        return $this->manage($user, $enrollment);
    }

    public function manage(User $user, Enrollment $enrollment): bool
    {
        return $this->isPlatformCourseManager($user)
            || $this->isAssignedFacultyWithStudentManagement($user, $enrollment->course);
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

    private function isAssignedFacultyWithStudentManagement(User $user, Course $course): bool
    {
        return $user->can(PermissionName::FACULTY_COURSES_MANAGE_STUDENTS->value)
            && $course->faculty()->whereKey($user->getKey())->exists();
    }

    private function isEnrollmentOwner(User $user, Enrollment $enrollment): bool
    {
        return $user->can(PermissionName::STUDENT_COURSE_VIEW->value)
            && $enrollment->user_id === $user->getKey();
    }
}
