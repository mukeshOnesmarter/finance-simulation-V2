<?php

namespace App\Models;

use App\Enums\FirmTeamRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FirmTeamMember extends Model
{
    use HasFactory;

    protected $fillable = [
        'firm_id',
        'user_id',
        'role_in_firm',
        'assigned_at',
        'assigned_by_faculty_id',
        'active',
        'removed_at',
        'removed_by_faculty_id',
        'removal_reason',
    ];

    protected function casts(): array
    {
        return [
            'role_in_firm' => FirmTeamRole::class,
            'assigned_at' => 'datetime',
            'active' => 'boolean',
            'removed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FirmTeamMember $teamMember): void {
            $teamMember->role_in_firm ??= FirmTeamRole::MEMBER;
            $teamMember->active ??= true;
        });
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedByFaculty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_faculty_id');
    }

    public function removedByFaculty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by_faculty_id');
    }

    public function markRemoved(?User $faculty = null, ?string $reason = null): self
    {
        $this->active = false;
        $this->removed_at = now();
        $this->removed_by_faculty_id = $faculty?->id;
        $this->removal_reason = $reason;
        $this->save();

        return $this;
    }
}
