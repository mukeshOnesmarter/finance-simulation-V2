<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\Firm;
use App\Models\User;

class FirmPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isPlatformCourseManager($user)
            || $user->can(PermissionName::FACULTY_COURSES_VIEW_FIRMS->value)
            || $user->can(PermissionName::STUDENT_COURSE_VIEW->value);
    }

    public function view(User $user, Firm $firm): bool
    {
        return $this->isPlatformCourseManager($user)
            || $this->isAssignedFacultyWithFirmAccess($user, $firm)
            || $this->isActiveStudentFirmMember($user, $firm);
    }

    public function create(User $user, Course $course): bool
    {
        return $this->isPlatformCourseManager($user)
            || $this->isAssignedFacultyWithFirmManagement($user, $course);
    }

    public function update(User $user, Firm $firm): bool
    {
        return $this->manage($user, $firm);
    }

    public function delete(User $user, Firm $firm): bool
    {
        return $this->manage($user, $firm);
    }

    public function manage(User $user, Firm $firm): bool
    {
        return $this->isPlatformCourseManager($user)
            || $this->isAssignedFacultyWithFirmManagement($user, $firm->course);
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

    private function isAssignedFacultyWithFirmAccess(User $user, Firm $firm): bool
    {
        return ($user->can(PermissionName::FACULTY_COURSES_VIEW_FIRMS->value)
                || $user->can(PermissionName::FACULTY_COURSES_MANAGE_FIRMS->value))
            && $firm->course->faculty()->whereKey($user->getKey())->exists();
    }

    private function isAssignedFacultyWithFirmManagement(User $user, Course $course): bool
    {
        return $user->can(PermissionName::FACULTY_COURSES_MANAGE_FIRMS->value)
            && $course->faculty()->whereKey($user->getKey())->exists();
    }

    private function isActiveStudentFirmMember(User $user, Firm $firm): bool
    {
        return $user->can(PermissionName::STUDENT_COURSE_VIEW->value)
            && $firm->teamMembers()
                ->where('user_id', $user->getKey())
                ->where('active', true)
                ->exists();
    }
}
