<?php

namespace App\Models;

use App\Enums\FirmState;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Firm extends Model
{
    use HasFactory, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'course_id',
        'firm_number',
        'name',
        'is_automated',
        'engine_seed',
        'state',
    ];

    protected function casts(): array
    {
        return [
            'is_automated' => 'boolean',
            'engine_seed' => 'integer',
            'state' => FirmState::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Firm $firm): void {
            $firm->id ??= (string) Str::uuid();
            $firm->state ??= FirmState::ACTIVE;
            $firm->is_automated ??= false;
            $firm->engine_seed ??= self::calculateEngineSeed($firm->course_id, $firm->id);
        });
    }

    public static function calculateEngineSeed(string $courseId, string $firmId): int
    {
        $hash = hash('sha256', $courseId.'|'.$firmId);
        $seed = hexdec(substr($hash, 0, 8)) % 2147483647;

        return max(1, $seed);
    }

    public function markAutomated(?User $actor = null, ?string $reason = null): self
    {
        $oldState = $this->state;
        $this->is_automated = true;
        $this->state = FirmState::AUTOMATED;
        $this->save();

        $this->logStateTransition('firm_state', $oldState->value, FirmState::AUTOMATED->value, $actor, $reason);

        return $this;
    }

    public function markActive(?User $actor = null, ?string $reason = null): self
    {
        $oldState = $this->state;
        $this->is_automated = false;
        $this->state = FirmState::ACTIVE;
        $this->save();

        $this->logStateTransition('firm_state', $oldState->value, FirmState::ACTIVE->value, $actor, $reason);

        return $this;
    }

    public function disband(?User $actor = null, ?string $reason = null): self
    {
        $oldState = $this->state;
        $this->state = FirmState::DISBANDED;
        $this->save();

        $this->logStateTransition('firm_state', $oldState->value, FirmState::DISBANDED->value, $actor, $reason);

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

    public function teamMembers(): HasMany
    {
        return $this->hasMany(FirmTeamMember::class);
    }

    public function activeMembers(): HasMany
    {
        return $this->hasMany(FirmTeamMember::class)
            ->where('active', true)
            ->whereNull('removed_at');
    }

    public function assignedEnrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'assigned_to_firm_id');
    }

    public function quarterDecisions(): HasMany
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
