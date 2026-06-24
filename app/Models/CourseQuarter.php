<?php

namespace App\Models;

use App\Enums\CourseQuarterState;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseQuarter extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'quarter_number',
        'start_date',
        'end_date',
        'state',
        'phase',
        'is_build_phase_final',
        'is_adversarial_phase_final',
        'is_post_bid_phase_final',
        'opened_at',
        'opened_by_faculty_id',
        'decision_deadline_at',
        'certification_deadline_at',
        'closed_at',
        'closed_by_faculty_id',
        'released_at',
        'closed_by_user_id',
        'close_reason',
    ];

    protected function casts(): array
    {
        return [
            'state' => CourseQuarterState::class,
            'is_build_phase_final' => 'boolean',
            'is_adversarial_phase_final' => 'boolean',
            'is_post_bid_phase_final' => 'boolean',
            'start_date' => 'date',
            'end_date' => 'date',
            'opened_at' => 'datetime',
            'decision_deadline_at' => 'datetime',
            'certification_deadline_at' => 'datetime',
            'closed_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CourseQuarter $courseQuarter): void {
            $courseQuarter->state ??= CourseQuarterState::LOCKED;
        });
    }

    public function open(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseQuarterState::PENDING, CourseQuarterState::OPEN, $actor, $reason, function (): void {
            $this->opened_at ??= now();
        });
    }

    public function closeDecisions(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseQuarterState::OPEN, CourseQuarterState::CLOSED_DECISIONS, $actor, $reason, function (): void {
            $this->closed_at ??= now();
        });
    }

    public function openForDecisions(?User $actor = null, ?string $reason = null): self
    {
        if ($this->state !== CourseQuarterState::LOCKED) {
            throw new DomainException('Course quarter must be in LOCKED before transitioning to OPEN.');
        }

        return $this->transitionState(CourseQuarterState::LOCKED, CourseQuarterState::OPEN, $actor, $reason, function () use ($actor): void {
            $this->opened_at ??= now();
            if ($actor !== null) {
                $this->opened_by_faculty_id = $actor->id;
            }
        }, 'course_quarter');
    }

    public function closeForDecisions(?User $actor = null, ?string $reason = null): self
    {
        if ($this->state !== CourseQuarterState::OPEN) {
            throw new DomainException('Course quarter must be in OPEN before transitioning to CLOSED.');
        }

        return $this->transitionState(CourseQuarterState::OPEN, CourseQuarterState::CLOSED, $actor, $reason, function () use ($actor): void {
            $this->closed_at ??= now();
            if ($actor !== null) {
                $this->closed_by_faculty_id = $actor->id;
            }
        }, 'course_quarter');
    }

    public function startProcessing(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseQuarterState::CLOSED_DECISIONS, CourseQuarterState::CLOSED_PROCESSING, $actor, $reason);
    }

    public function release(?User $actor = null, ?string $reason = null): self
    {
        return $this->transitionState(CourseQuarterState::CLOSED_PROCESSING, CourseQuarterState::CLOSED_RELEASED, $actor, $reason, function (): void {
            $this->released_at ??= now();
        });
    }

    private function transitionState(CourseQuarterState $expectedState, CourseQuarterState $targetState, ?User $actor = null, ?string $reason = null, ?callable $beforeSave = null, string $logName = 'course_quarter_state'): self
    {
        if ($this->state === $targetState) {
            return $this;
        }

        if ($this->state !== $expectedState) {
            throw new DomainException("Course quarter must be in {$expectedState->value} before transitioning to {$targetState->value}.");
        }

        $oldState = $this->state;
        $this->state = $targetState;

        if ($beforeSave !== null) {
            $beforeSave();
        }

        $this->save();

        $this->logStateTransition($logName, $oldState->value, $targetState->value, $actor, $reason);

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

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function openedByFaculty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_faculty_id');
    }

    public function closedByFaculty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_faculty_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    public function firmQuarterDecisions(): HasMany
    {
        return $this->hasMany(FirmQuarterDecision::class);
    }

    public function engineResults(): HasMany
    {
        return $this->hasMany(EngineResult::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }
}
