<?php

namespace App\Models;

use App\Enums\EnrollmentState;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Enrollment extends Model
{
    use HasFactory, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'course_id',
        'user_id',
        'invitation_id',
        'state',
        'invited_at',
        'invited_by_faculty_id',
        'registered_at',
        'assigned_to_firm_id',
        'assigned_at',
        'paid_at',
        'payment_amount',
    ];

    protected function casts(): array
    {
        return [
            'state' => EnrollmentState::class,
            'invited_at' => 'datetime',
            'registered_at' => 'datetime',
            'assigned_at' => 'datetime',
            'paid_at' => 'datetime',
            'payment_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Enrollment $enrollment): void {
            $enrollment->state ??= EnrollmentState::INVITED;
        });
    }

    public function markEnrolled(?User $actor = null, ?string $reason = null): self
    {
        $oldState = $this->state;
        $this->state = EnrollmentState::ENROLLED;
        $this->registered_at ??= now();
        $this->save();

        $this->logStateTransition('enrollment_state', $oldState->value, EnrollmentState::ENROLLED->value, $actor, $reason);

        return $this;
    }

    public function markAssigned(Firm $firm, ?User $actor = null, ?string $reason = null): self
    {
        if ($this->course_id === null) {
            throw new DomainException('Enrollment must belong to a course before it can be assigned to a firm.');
        }

        if ($firm->course_id !== $this->course_id) {
            throw new DomainException('Enrollment can only be assigned to a firm in the same course.');
        }

        $oldState = $this->state;
        $this->assigned_to_firm_id = $firm->id;
        $this->assigned_at ??= now();
        $this->state = EnrollmentState::ASSIGNED;
        $this->save();

        $this->logStateTransition('enrollment_state', $oldState->value, EnrollmentState::ASSIGNED->value, $actor, $reason);

        return $this;
    }


    public function markUnassigned(?User $actor = null, ?string $reason = null): self
    {
        if ($this->state !== EnrollmentState::ASSIGNED) {
            throw new DomainException('Enrollment must be assigned before it can be unassigned from a firm.');
        }

        $oldState = $this->state;
        $this->assigned_to_firm_id = null;
        $this->assigned_at = null;
        $this->state = EnrollmentState::ENROLLED;
        $this->save();

        $this->logStateTransition('enrollment_state', $oldState->value, EnrollmentState::ENROLLED->value, $actor, $reason);

        return $this;
    }
    public function markActive(?User $actor = null, ?string $reason = null): self
    {
        $oldState = $this->state;
        $this->state = EnrollmentState::ACTIVE;
        $this->save();

        $this->logStateTransition('enrollment_state', $oldState->value, EnrollmentState::ACTIVE->value, $actor, $reason);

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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invitedByFaculty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_faculty_id');
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }

    public function assignedFirm(): BelongsTo
    {
        return $this->belongsTo(Firm::class, 'assigned_to_firm_id');
    }

    public function certificate(): HasOne
    {
        return $this->hasOne(Certificate::class);
    }
}

