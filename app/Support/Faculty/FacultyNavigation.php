<?php

namespace App\Support\Faculty;

class FacultyNavigation
{
    /**
     * @return array<int, array{label: string, route: string, active: string}>
     */
    public static function items(): array
    {
        return [
            [
                'label' => 'Dashboard',
                'route' => 'faculty.dashboard',
                'active' => 'faculty.dashboard*',
            ],
            [
                'label' => 'My Courses',
                'route' => 'faculty.courses.index',
                'active' => 'faculty.courses.*',
            ],
            [
                'label' => 'Notifications',
                'route' => 'faculty.notifications.index',
                'active' => 'faculty.notifications.*',
            ],
        ];
    }

    /**
     * @param array{active: string} $item
     */
    public static function isActive(array $item): bool
    {
        return request()->routeIs($item['active']);
    }
}
