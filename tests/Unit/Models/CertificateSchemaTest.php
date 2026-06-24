<?php

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function certificateSchemaRelations(): array
{
    $course = Course::factory()->create();
    $user = User::factory()->create();
    $issuer = User::factory()->create();
    $revoker = User::factory()->create();
    $firm = Firm::factory()->for($course)->create();
    $quarter = CourseQuarter::factory()->for($course)->create();
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $user->id,
        'assigned_to_firm_id' => $firm->id,
    ]);

    return compact('course', 'user', 'issuer', 'revoker', 'firm', 'quarter', 'enrollment');
}

function certificateSchemaCreate(array $overrides = []): Certificate
{
    $relations = certificateSchemaRelations();

    return Certificate::factory()->create(array_merge([
        'course_id' => $relations['course']->id,
        'enrollment_id' => $relations['enrollment']->id,
        'user_id' => $relations['user']->id,
        'firm_id' => $relations['firm']->id,
        'course_quarter_id' => $relations['quarter']->id,
        'issued_by_user_id' => $relations['issuer']->id,
        'revoked_by_user_id' => $relations['revoker']->id,
    ], $overrides));
}

it('creates the certificates table with expected columns', function () {
    expect(Schema::hasTable('certificates'))->toBeTrue();

    foreach ([
        'id',
        'certificate_number',
        'course_id',
        'enrollment_id',
        'user_id',
        'firm_id',
        'course_quarter_id',
        'status',
        'issued_at',
        'issued_by_user_id',
        'revoked_at',
        'revoked_by_user_id',
        'revocation_reason',
        'metadata',
        'created_at',
        'updated_at',
    ] as $column) {
        expect(Schema::hasColumn('certificates', $column))->toBeTrue();
    }
});

it('uses uuid ids and unique certificate numbers', function () {
    $certificate = certificateSchemaCreate();

    expect(Str::isUuid($certificate->id))->toBeTrue();

    expect(fn () => certificateSchemaCreate([
        'certificate_number' => $certificate->certificate_number,
    ]))->toThrow(QueryException::class);
});

it('prevents duplicate certificates for the same enrollment', function () {
    $relations = certificateSchemaRelations();

    Certificate::factory()->create([
        'course_id' => $relations['course']->id,
        'enrollment_id' => $relations['enrollment']->id,
        'user_id' => $relations['user']->id,
    ]);

    expect(fn () => Certificate::factory()->create([
        'course_id' => $relations['course']->id,
        'enrollment_id' => $relations['enrollment']->id,
        'user_id' => $relations['user']->id,
    ]))->toThrow(QueryException::class);
});

it('defaults status to issued pending generation', function () {
    $relations = certificateSchemaRelations();

    $certificate = Certificate::query()->create([
        'certificate_number' => 'FLEXEE-CF-TEST-DEFAULT',
        'course_id' => $relations['course']->id,
        'enrollment_id' => $relations['enrollment']->id,
        'user_id' => $relations['user']->id,
    ]);

    expect($certificate->refresh()->status)->toBe(Certificate::STATUS_ISSUED_PENDING_GENERATION);
});

it('casts dates and metadata', function () {
    $certificate = certificateSchemaCreate([
        'issued_at' => now(),
        'revoked_at' => now()->addDay(),
        'metadata' => ['source' => 'schema-test'],
    ]);

    expect($certificate->issued_at)->toBeInstanceOf(Illuminate\Support\Carbon::class)
        ->and($certificate->revoked_at)->toBeInstanceOf(Illuminate\Support\Carbon::class)
        ->and($certificate->metadata)->toBe(['source' => 'schema-test']);
});

it('resolves certificate relationships', function () {
    $relations = certificateSchemaRelations();
    $certificate = Certificate::factory()->create([
        'course_id' => $relations['course']->id,
        'enrollment_id' => $relations['enrollment']->id,
        'user_id' => $relations['user']->id,
        'firm_id' => $relations['firm']->id,
        'course_quarter_id' => $relations['quarter']->id,
        'issued_by_user_id' => $relations['issuer']->id,
        'revoked_by_user_id' => $relations['revoker']->id,
    ]);

    expect($certificate->course->is($relations['course']))->toBeTrue()
        ->and($certificate->enrollment->is($relations['enrollment']))->toBeTrue()
        ->and($certificate->user->is($relations['user']))->toBeTrue()
        ->and($certificate->firm->is($relations['firm']))->toBeTrue()
        ->and($certificate->courseQuarter->is($relations['quarter']))->toBeTrue()
        ->and($certificate->issuedBy->is($relations['issuer']))->toBeTrue()
        ->and($certificate->revokedBy->is($relations['revoker']))->toBeTrue();
});

it('cascades when course enrollment or user is deleted', function (string $relation) {
    $relations = certificateSchemaRelations();
    $certificate = Certificate::factory()->create([
        'course_id' => $relations['course']->id,
        'enrollment_id' => $relations['enrollment']->id,
        'user_id' => $relations['user']->id,
        'firm_id' => $relations['firm']->id,
        'course_quarter_id' => $relations['quarter']->id,
    ]);

    $relations[$relation]->delete();

    expect(Certificate::query()->whereKey($certificate->id)->exists())->toBeFalse();
})->with(['course', 'enrollment', 'user']);

it('nulls optional relationships when related records are deleted', function (string $relation, string $column) {
    $relations = certificateSchemaRelations();
    $certificate = Certificate::factory()->create([
        'course_id' => $relations['course']->id,
        'enrollment_id' => $relations['enrollment']->id,
        'user_id' => $relations['user']->id,
        'firm_id' => $relations['firm']->id,
        'course_quarter_id' => $relations['quarter']->id,
        'issued_by_user_id' => $relations['issuer']->id,
        'revoked_by_user_id' => $relations['revoker']->id,
    ]);

    $relations[$relation]->delete();

    expect($certificate->refresh()->{$column})->toBeNull();
})->with([
    ['firm', 'firm_id'],
    ['quarter', 'course_quarter_id'],
    ['issuer', 'issued_by_user_id'],
    ['revoker', 'revoked_by_user_id'],
]);

it('exposes inverse relationships', function () {
    $relations = certificateSchemaRelations();
    $certificate = Certificate::factory()->create([
        'course_id' => $relations['course']->id,
        'enrollment_id' => $relations['enrollment']->id,
        'user_id' => $relations['user']->id,
        'firm_id' => $relations['firm']->id,
        'course_quarter_id' => $relations['quarter']->id,
        'issued_by_user_id' => $relations['issuer']->id,
        'revoked_by_user_id' => $relations['revoker']->id,
    ]);

    expect($relations['course']->certificates()->whereKey($certificate->id)->exists())->toBeTrue()
        ->and($relations['enrollment']->certificate?->is($certificate))->toBeTrue()
        ->and($relations['user']->certificates()->whereKey($certificate->id)->exists())->toBeTrue()
        ->and($relations['firm']->certificates()->whereKey($certificate->id)->exists())->toBeTrue()
        ->and($relations['quarter']->certificates()->whereKey($certificate->id)->exists())->toBeTrue()
        ->and($relations['issuer']->issuedCertificates()->whereKey($certificate->id)->exists())->toBeTrue()
        ->and($relations['revoker']->revokedCertificates()->whereKey($certificate->id)->exists())->toBeTrue();
});
