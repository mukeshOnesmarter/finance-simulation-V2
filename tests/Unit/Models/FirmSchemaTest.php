<?php

use App\Enums\FirmState;
use App\Enums\FirmTeamRole;
use App\Models\Course;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('creates the firm schema', function () {
    expect(Schema::hasTable('firms'))->toBeTrue()
        ->and(Schema::hasColumns('firms', [
            'id',
            'course_id',
            'firm_number',
            'name',
            'is_automated',
            'engine_seed',
            'state',
            'created_at',
            'updated_at',
        ]))->toBeTrue()
        ->and(Schema::hasTable('firm_team_members'))->toBeTrue()
        ->and(Schema::hasColumns('firm_team_members', [
            'id',
            'firm_id',
            'user_id',
            'role_in_firm',
            'assigned_at',
            'assigned_by_faculty_id',
            'active',
            'created_at',
            'updated_at',
        ]))->toBeTrue();
});

it('creates firms with uuid ids', function () {
    $firm = Firm::factory()->create();

    expect(Str::isUuid($firm->id))->toBeTrue();
});

it('belongs to a course and courses have many firms', function () {
    $course = Course::factory()->create();
    $firstFirm = Firm::factory()->for($course)->create(['firm_number' => 1]);
    $secondFirm = Firm::factory()->for($course)->create(['firm_number' => 2]);

    expect($firstFirm->course->is($course))->toBeTrue()
        ->and($course->firms)->toHaveCount(2)
        ->and($course->firms->first()->is($firstFirm))->toBeTrue()
        ->and($course->firms->last()->is($secondFirm))->toBeTrue();
});

it('defaults firm state to active', function () {
    $firm = Firm::factory()->create(['state' => null]);

    expect($firm->refresh()->state)->toBe(FirmState::ACTIVE);
});

it('prevents duplicate firm numbers within the same course', function () {
    $course = Course::factory()->create();

    Firm::factory()->for($course)->create(['firm_number' => 1]);

    expect(fn () => Firm::factory()->for($course)->create(['firm_number' => 1]))
        ->toThrow(QueryException::class);
});

it('allows the same firm number across different courses', function () {
    Firm::factory()->create(['firm_number' => 1]);
    Firm::factory()->create(['firm_number' => 1]);

    expect(Firm::where('firm_number', 1)->count())->toBe(2);
});

it('populates deterministic engine seeds from course and firm ids', function () {
    $course = Course::factory()->create();
    $firmId = (string) Str::uuid();
    $expectedSeed = Firm::calculateEngineSeed($course->id, $firmId);

    $firm = Firm::factory()->for($course)->create([
        'id' => $firmId,
        'firm_number' => 1,
        'engine_seed' => null,
    ]);

    expect($firm->engine_seed)->toBeInt()
        ->and($firm->engine_seed)->toBe($expectedSeed)
        ->and(Firm::calculateEngineSeed($course->id, $firmId))->toBe($expectedSeed);
});

it('cascades firms when a course is deleted', function () {
    $course = Course::factory()->create();
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1]);

    $course->delete();

    $this->assertDatabaseMissing('firms', [
        'id' => $firm->id,
    ]);
});

it('links firm team members to firms and users', function () {
    $firm = Firm::factory()->create();
    $user = User::factory()->create();

    $membership = FirmTeamMember::factory()->for($firm)->for($user)->create();

    expect($membership->firm->is($firm))->toBeTrue()
        ->and($membership->user->is($user))->toBeTrue()
        ->and($firm->teamMembers()->first()->is($membership))->toBeTrue()
        ->and($user->firmTeamMemberships()->first()->is($membership))->toBeTrue()
        ->and($user->firms()->first()->is($firm))->toBeTrue();
});

it('defaults firm team member role to member', function () {
    $membership = FirmTeamMember::factory()->create(['role_in_firm' => null]);

    expect($membership->refresh()->role_in_firm)->toBe(FirmTeamRole::MEMBER)
        ->and($membership->active)->toBeTrue();
});

it('prevents duplicate firm user pairs', function () {
    $firm = Firm::factory()->create();
    $user = User::factory()->create();

    FirmTeamMember::factory()->for($firm)->for($user)->create();

    expect(fn () => FirmTeamMember::factory()->for($firm)->for($user)->create())
        ->toThrow(QueryException::class);
});

it('cascades firm team members when a firm is deleted', function () {
    $firm = Firm::factory()->create();
    $membership = FirmTeamMember::factory()->for($firm)->create();

    $firm->delete();

    $this->assertDatabaseMissing('firm_team_members', [
        'id' => $membership->id,
    ]);
});

it('restricts deleting users referenced by firm team members', function () {
    $user = User::factory()->create();

    FirmTeamMember::factory()->for($user)->create();

    expect(fn () => $user->delete())->toThrow(QueryException::class);
});

it('sets assigned by faculty to null when the assigning user is deleted', function () {
    $assignedByFaculty = User::factory()->create();
    $membership = FirmTeamMember::factory()->create([
        'assigned_by_faculty_id' => $assignedByFaculty->id,
    ]);

    $assignedByFaculty->delete();

    expect($membership->refresh()->assigned_by_faculty_id)->toBeNull();
});
