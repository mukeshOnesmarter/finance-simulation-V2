<?php

namespace App\Models;

use App\Enums\CourseState;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Course extends Model
{
    use HasFactory, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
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
    ];

    protected function casts(): array
    {
        return [
            'state' => CourseState::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'license_fee_per_student_usd' => 'decimal:2',
            'total_invoice_usd' => 'decimal:2',
            'ai_analysis_enabled' => 'boolean',
            'industry_config' => 'array',
            'deployed_to_faculty_at' => 'datetime',
            'deployed_to_students_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Course $course): void {
            $course->session_code ??= self::generateSessionCode();
            $course->join_code ??= self::generateJoinCode();
            $course->state ??= CourseState::CREATED;
            $course->timezone ??= 'UTC';
            $course->industry_config ??= [];
        });
    }

    public static function generateSessionCode(): string
    {
        do {
            $code = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (self::where('session_code', $code)->exists());

        return $code;
    }

    public static function generateJoinCode(): string
    {
        do {
            $code = Str::random(12);
        } while (self::where('join_code', $code)->exists());

        return $code;
    }

    public function advanceToQuartersConfigured(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseState::CREATED, CourseState::QUARTERS_CONFIGURED, $actor, $reason);
    }

    public function advanceToDecisionsConfigured(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseState::QUARTERS_CONFIGURED, CourseState::DECISIONS_CONFIGURED, $actor, $reason);
    }

    public function advanceToDemandGenerated(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseState::DECISIONS_CONFIGURED, CourseState::DEMAND_GENERATED, $actor, $reason);
    }

    public function advanceToFacultyAssigned(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseState::DEMAND_GENERATED, CourseState::FACULTY_ASSIGNED, $actor, $reason);
    }

    public function advanceToDeployedToFaculty(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseState::FACULTY_ASSIGNED, CourseState::DEPLOYED_TO_FACULTY, $actor, $reason);
    }

    public function advanceToFacultyStudentsInvited(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseState::DEPLOYED_TO_FACULTY, CourseState::FACULTY_STUDENTS_INVITED, $actor, $reason);
    }

    public function advanceToFacultyGroupsFormed(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseState::FACULTY_STUDENTS_INVITED, CourseState::FACULTY_GROUPS_FORMED, $actor, $reason);
    }

    public function advanceToDeployedToStudents(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseState::FACULTY_GROUPS_FORMED, CourseState::DEPLOYED_TO_STUDENTS, $actor, $reason);
    }

    public function advanceToActive(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseState::DEPLOYED_TO_STUDENTS, CourseState::ACTIVE, $actor, $reason);
    }

    public function advanceToCompleted(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseState::ACTIVE, CourseState::COMPLETED, $actor, $reason);
    }

    private function transitionState(CourseState $expectedState, CourseState $targetState, ?User $actor = null, ?string $reason = null): self
    {
        if ($this->state === $targetState) {
            return $this;
        }

        if ($this->state !== $expectedState) {
            throw new DomainException("Course must be in {$expectedState->value} before transitioning to {$targetState->value}.");
        }

        $oldState = $this->state;
        $this->state = $targetState;
        $this->save();

        $this->logStateTransition('course_state', $oldState->value, $targetState->value, $actor, $reason);

        return $this;
    }

    private function logStateTransition(string $logName, string $oldState, string $newState, ?User $actor = null, ?string $reason = null): void
    {
        $activity = activity($logName)
            ->performedOn($this)
            ->withProperties([
                'old_state' => $oldState,
                'new_state' => $newState,
                'reason' => $reason,
            ]);

        if ($actor !== null) {
            $activity->causedBy($actor);
        }

        $activity->log('state transitioned');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(Scenario::class);
    }

    public function primaryFaculty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'primary_faculty_user_id');
    }

    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_admin_user_id');
    }

    public function quarters(): HasMany
    {
        return $this->hasMany(CourseQuarter::class);
    }

    public function decisionEnablements(): HasMany
    {
        return $this->hasMany(CourseQuarterDecisionEnabled::class);
    }

    public function firms(): HasMany
    {
        return $this->hasMany(Firm::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    public function facultyAssignments(): HasMany
    {
        return $this->hasMany(CourseFaculty::class);
    }

    public function faculty(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_faculty')
            ->withPivot(['id', 'role', 'added_by_admin_id', 'added_at'])
            ->withTimestamps();
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }
}

