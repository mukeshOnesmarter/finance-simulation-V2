<?php

use App\Enums\CourseState;
use App\Support\Faculty\FacultyCourseAction;
use App\Support\Faculty\FacultyCourseActionResolver;

function resolveFacultyCourseAction(CourseState $state): FacultyCourseAction
{
    return (new FacultyCourseActionResolver())->resolve($state, ['course' => 'course-uuid']);
}

it('maps every course state to a faculty course action', function () {
    $resolver = new FacultyCourseActionResolver();

    foreach (CourseState::cases() as $state) {
        $action = $resolver->resolve($state);

        expect($action)->toBeInstanceOf(FacultyCourseAction::class)
            ->and($action->label)->not->toBeEmpty()
            ->and($action->description)->not->toBeEmpty()
            ->and($action->status)->not->toBeEmpty()
            ->and($action->badgeStyle())->toBe($action->status);
    }
});

it('marks admin setup states as not actionable', function (CourseState $state) {
    $action = resolveFacultyCourseAction($state);

    expect($action->label)->toBe('Awaiting Admin Setup')
        ->and($action->isActionable)->toBeFalse()
        ->and($action->routeName)->toBeNull()
        ->and($action->routeParameters)->toBeNull()
        ->and($action->status)->toBe('pending');
})->with([
    CourseState::CREATED,
    CourseState::QUARTERS_CONFIGURED,
    CourseState::DECISIONS_CONFIGURED,
    CourseState::DEMAND_GENERATED,
    CourseState::FACULTY_ASSIGNED,
]);

it('maps deployed to faculty to begin invitations', function () {
    $action = resolveFacultyCourseAction(CourseState::DEPLOYED_TO_FACULTY);

    expect($action->label)->toBe('Begin Invitations')
        ->and($action->isActionable)->toBeTrue()
        ->and($action->status)->toBe('ready');
});

it('maps faculty students invited to continue invitations', function () {
    $action = resolveFacultyCourseAction(CourseState::FACULTY_STUDENTS_INVITED);

    expect($action->label)->toBe('Continue Invitations')
        ->and($action->isActionable)->toBeTrue()
        ->and($action->status)->toBe('in_progress');
});

it('maps faculty groups formed to review groups', function () {
    $action = resolveFacultyCourseAction(CourseState::FACULTY_GROUPS_FORMED);

    expect($action->label)->toBe('Review Groups')
        ->and($action->isActionable)->toBeTrue()
        ->and($action->status)->toBe('in_progress');
});

it('maps deployed to students to view active course', function () {
    $action = resolveFacultyCourseAction(CourseState::DEPLOYED_TO_STUDENTS);

    expect($action->label)->toBe('View Active Course')
        ->and($action->isActionable)->toBeTrue()
        ->and($action->status)->toBe('active');
});

it('maps active to monitor course', function () {
    $action = resolveFacultyCourseAction(CourseState::ACTIVE);

    expect($action->label)->toBe('Monitor Course')
        ->and($action->isActionable)->toBeTrue()
        ->and($action->status)->toBe('active');
});

it('maps completed to view completed course', function () {
    $action = resolveFacultyCourseAction(CourseState::COMPLETED);

    expect($action->label)->toBe('View Completed Course')
        ->and($action->isActionable)->toBeTrue()
        ->and($action->status)->toBe('complete');
});

it('uses only the future faculty course show route when it exists', function () {
    foreach (CourseState::cases() as $state) {
        $action = resolveFacultyCourseAction($state);

        expect($action->routeName)->toBeNull()
            ->and($action->routeName)->not->toBeIn([
                'faculty.invitations.index',
                'faculty.invitations.create',
                'faculty.firms.index',
                'faculty.groups.index',
                'faculty.deploy-to-students',
            ]);
    }
});
