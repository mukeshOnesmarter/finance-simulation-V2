<?php

namespace App\Support\Faculty;

use App\Enums\CourseState;
use Throwable;

final class FacultyCourseActionResolver
{
    public function resolve(CourseState $state, ?array $routeParameters = null): FacultyCourseAction
    {
        return match ($state) {
            CourseState::CREATED,
            CourseState::QUARTERS_CONFIGURED,
            CourseState::DECISIONS_CONFIGURED,
            CourseState::DEMAND_GENERATED,
            CourseState::FACULTY_ASSIGNED => $this->action(
                label: 'Awaiting Admin Setup',
                description: 'The course is still being configured by the admin team.',
                isActionable: false,
                status: 'pending',
            ),
            CourseState::DEPLOYED_TO_FACULTY => $this->action(
                label: 'Begin Invitations',
                description: 'The course is ready for faculty to begin the invitation workflow.',
                isActionable: true,
                status: 'ready',
                routeParameters: $routeParameters,
            ),
            CourseState::FACULTY_STUDENTS_INVITED => $this->action(
                label: 'Continue Invitations',
                description: 'Student invitations have started and can continue from the faculty course area.',
                isActionable: true,
                status: 'in_progress',
                routeParameters: $routeParameters,
            ),
            CourseState::FACULTY_GROUPS_FORMED => $this->action(
                label: 'Review Groups',
                description: 'Student groups are formed and ready for faculty review.',
                isActionable: true,
                status: 'in_progress',
                routeParameters: $routeParameters,
            ),
            CourseState::DEPLOYED_TO_STUDENTS => $this->action(
                label: 'View Active Course',
                description: 'The course has been deployed to students and is ready to view.',
                isActionable: true,
                status: 'active',
                routeParameters: $routeParameters,
            ),
            CourseState::ACTIVE => $this->action(
                label: 'Monitor Course',
                description: 'The course is active and can be monitored by faculty.',
                isActionable: true,
                status: 'active',
                routeParameters: $routeParameters,
            ),
            CourseState::COMPLETED => $this->action(
                label: 'View Completed Course',
                description: 'The course is complete and available for review.',
                isActionable: true,
                status: 'complete',
                routeParameters: $routeParameters,
            ),
        };
    }

    private function action(
        string $label,
        string $description,
        bool $isActionable,
        string $status,
        ?array $routeParameters = null,
    ): FacultyCourseAction {
        $routeName = $isActionable && $this->routeExists('faculty.courses.show')
            ? 'faculty.courses.show'
            : null;

        return new FacultyCourseAction(
            label: $label,
            description: $description,
            routeName: $routeName,
            routeParameters: $routeName === null ? null : $routeParameters,
            isActionable: $isActionable,
            status: $status,
        );
    }

    private function routeExists(string $routeName): bool
    {
        try {
            return function_exists('app')
                && app()->bound('router')
                && app('router')->has($routeName);
        } catch (Throwable) {
            return false;
        }
    }
}
