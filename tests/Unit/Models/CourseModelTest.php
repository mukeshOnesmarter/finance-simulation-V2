<?php

use App\Enums\CourseState;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\Institution;
use App\Models\Scenario;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('creates the courses and course faculty schema', function () {
    expect(Schema::hasTable('courses'))->toBeTrue()
        ->and(Schema::hasColumns('courses', [
            'id',
            'scenario_id',
            'institution_id',
            'primary_faculty_user_id',
            'created_by_admin_user_id',
            'name',
            'session_code',
            'join_code',
            'state',
            'start_date',
            'end_date',
            'timezone',
            'num_quarters',
            'num_firms',
            'days_per_quarter',
            'max_students',
            'license_fee_per_student_usd',
            'total_invoice_usd',
            'payment_mode',
            'payment_status',
            'ai_analysis_enabled',
            'industry_config',
            'deployed_to_faculty_at',
            'deployed_to_students_at',
            'completed_at',
            'created_at',
            'updated_at',
        ]))->toBeTrue()
        ->and(Schema::hasTable('course_faculty'))->toBeTrue()
        ->and(Schema::hasColumns('course_faculty', [
            'id',
            'course_id',
            'user_id',
            'role',
            'added_by_admin_id',
            'added_at',
            'created_at',
            'updated_at',
        ]))->toBeTrue();
});

it('creates courses with uuid ids default state generated codes and v2 fields', function () {
    $course = Course::factory()->create([
        'session_code' => null,
        'join_code' => null,
        'state' => null,
        'timezone' => null,
    ]);

    expect(Str::isUuid($course->id))->toBeTrue()
        ->and($course->getKeyType())->toBe('string')
        ->and($course->getIncrementing())->toBeFalse()
        ->and($course->state)->toBe(CourseState::CREATED)
        ->and($course->timezone)->toBe('UTC')
        ->and($course->num_quarters)->toBe(4)
        ->and($course->num_firms)->toBe(6)
        ->and($course->days_per_quarter)->toBe(7)
        ->and($course->max_students)->toBe(120)
        ->and($course->license_fee_per_student_usd)->toBe('49.00')
        ->and($course->total_invoice_usd)->toBe('5880.00')
        ->and($course->payment_mode)->toBe('invoice')
        ->and($course->payment_status)->toBe('pending')
        ->and($course->ai_analysis_enabled)->toBeFalse()
        ->and($course->industry_config)->toBe([])
        ->and($course->start_date)->not->toBeNull()
        ->and($course->end_date)->not->toBeNull()
        ->and($course->session_code)->toMatch('/^\d{8}$/')
        ->and($course->join_code)->toMatch('/^[A-Za-z0-9]{12}$/');
});

it('defaults industry config to an empty array through casting', function () {
    $course = Course::create([
        'scenario_id' => Scenario::factory()->create()->id,
        'institution_id' => Institution::factory()->create()->id,
        'primary_faculty_user_id' => User::factory()->create()->id,
        'created_by_admin_user_id' => User::factory()->create()->id,
        'name' => 'Industry Config Default Course',
        'num_quarters' => 4,
        'num_firms' => 6,
    ]);

    expect($course->refresh()->industry_config)->toBe([]);
});

it('persists and casts custom industry config values', function () {
    $course = Course::factory()->create([
        'industry_config' => [
            'gdp_growth' => 5.0,
            'gdp_drift' => 0.5,
            'demand_profile' => 'stable_growth',
        ],
    ]);

    expect($course->refresh()->industry_config)->toEqual([
        'gdp_growth' => 5.0,
        'gdp_drift' => 0.5,
        'demand_profile' => 'stable_growth',
    ]);
});

it('creates courses through the factory with industry config support', function () {
    $course = Course::factory()->create();

    expect($course->exists)->toBeTrue()
        ->and($course->industry_config)->toBe([]);
});
it('defines the course industry config migration as PostgreSQL jsonb with empty object default', function () {
    $migration = file_get_contents(database_path('migrations/2026_05_17_160007_create_courses_table.php'));

    expect($migration)->toContain("jsonb('industry_config')")
        ->and($migration)->toContain("default('{}')")
        ->and($migration)->not->toContain('nullableUuidMorphs')
        ->and($migration)->not->toContain("default(DB::raw(\"'[]'::jsonb\"))");
});
it('creates course faculty rows with auto increment ids default role and added at support', function () {
    $courseFaculty = CourseFaculty::create([
        'course_id' => Course::factory()->create()->id,
        'user_id' => User::factory()->create()->id,
        'added_by_admin_id' => User::factory()->create()->id,
        'added_at' => now(),
    ]);

    $courseFaculty->refresh();

    expect($courseFaculty->id)->toBeInt()
        ->and($courseFaculty->role)->toBe('co')
        ->and($courseFaculty->added_at)->not->toBeNull();
});

it('relates courses to institutions scenarios and users', function () {
    $institution = Institution::factory()->create();
    $scenario = Scenario::factory()->create();
    $primaryFaculty = User::factory()->create();
    $admin = User::factory()->create();

    $course = Course::factory()->create([
        'institution_id' => $institution->id,
        'scenario_id' => $scenario->id,
        'primary_faculty_user_id' => $primaryFaculty->id,
        'created_by_admin_user_id' => $admin->id,
    ]);

    expect($course->institution->is($institution))->toBeTrue()
        ->and($institution->courses()->first()->is($course))->toBeTrue()
        ->and($course->scenario->is($scenario))->toBeTrue()
        ->and($scenario->courses()->first()->is($course))->toBeTrue()
        ->and($course->primaryFaculty->is($primaryFaculty))->toBeTrue()
        ->and($primaryFaculty->primaryCourses()->first()->is($course))->toBeTrue()
        ->and($course->createdByAdmin->is($admin))->toBeTrue()
        ->and($admin->createdCourses()->first()->is($course))->toBeTrue();
});

it('relates course faculty assignments to courses users and admins', function () {
    $course = Course::factory()->create();
    $faculty = User::factory()->create();
    $admin = User::factory()->create();

    $assignment = CourseFaculty::create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_by_admin_id' => $admin->id,
        'added_at' => now(),
    ]);

    expect($assignment->course->is($course))->toBeTrue()
        ->and($assignment->user->is($faculty))->toBeTrue()
        ->and($assignment->addedByAdmin->is($admin))->toBeTrue()
        ->and($course->facultyAssignments()->first()->is($assignment))->toBeTrue()
        ->and($course->faculty()->first()->is($faculty))->toBeTrue()
        ->and($faculty->courseFacultyAssignments()->first()->is($assignment))->toBeTrue()
        ->and($faculty->facultyCourses()->first()->is($course))->toBeTrue()
        ->and($admin->addedCourseFacultyAssignments()->first()->is($assignment))->toBeTrue();
});

it('enforces globally unique session and join codes', function () {
    $existing = Course::factory()->create([
        'session_code' => '12345678',
        'join_code' => 'ABCDEFGHIJKL',
    ]);

    expect(fn () => Course::factory()->create([
        'session_code' => $existing->session_code,
        'join_code' => 'MNOPQRSTUVWX',
    ]))->toThrow(QueryException::class);
});

it('enforces globally unique join codes', function () {
    $existing = Course::factory()->create([
        'session_code' => '87654321',
        'join_code' => 'ABCDEFGHIJKL',
    ]);

    expect(fn () => Course::factory()->create([
        'session_code' => '11112222',
        'join_code' => $existing->join_code,
    ]))->toThrow(QueryException::class);
});

it('cascades course faculty assignments when a course is deleted', function () {
    $course = Course::factory()->create();
    $assignment = CourseFaculty::create([
        'course_id' => $course->id,
        'user_id' => User::factory()->create()->id,
        'role' => 'co',
    ]);

    $course->delete();

    $this->assertDatabaseMissing('course_faculty', [
        'id' => $assignment->id,
    ]);
});

it('sets nullable course user references to null when referenced users are deleted', function () {
    $primaryFaculty = User::factory()->create();
    $admin = User::factory()->create();
    $course = Course::factory()->create([
        'primary_faculty_user_id' => $primaryFaculty->id,
        'created_by_admin_user_id' => $admin->id,
    ]);

    $primaryFaculty->delete();
    $admin->delete();

    $course->refresh();

    expect($course->primary_faculty_user_id)->toBeNull()
        ->and($course->created_by_admin_user_id)->toBeNull();
});

it('sets added by admin references to null when admin users are deleted', function () {
    $admin = User::factory()->create();
    $assignment = CourseFaculty::create([
        'course_id' => Course::factory()->create()->id,
        'user_id' => User::factory()->create()->id,
        'role' => 'co',
        'added_by_admin_id' => $admin->id,
    ]);

    $admin->delete();

    expect($assignment->refresh()->added_by_admin_id)->toBeNull();
});

it('restricts deleting scenarios referenced by courses', function () {
    $scenario = Scenario::factory()->create();
    Course::factory()->create(['scenario_id' => $scenario->id]);

    expect(fn () => $scenario->delete())->toThrow(QueryException::class);
});

it('restricts deleting institutions referenced by courses', function () {
    $institution = Institution::factory()->create();
    Course::factory()->create(['institution_id' => $institution->id]);

    expect(fn () => $institution->delete())->toThrow(QueryException::class);
});

it('restricts deleting users referenced by course faculty assignments', function () {
    $faculty = User::factory()->create();
    CourseFaculty::create([
        'course_id' => Course::factory()->create()->id,
        'user_id' => $faculty->id,
        'role' => 'co',
    ]);

    expect(fn () => $faculty->delete())->toThrow(QueryException::class);
});




