<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Invitation extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'email',
        'token',
        'expires_at',
        'used_at',
        'sent_at',
        'sent_by_faculty_id',
        'superseded_at',
        'superseded_by_invitation_id',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'sent_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Invitation $invitation): void {
            $invitation->token ??= Str::random(40);
            $invitation->expires_at ??= now()->addDays(7);
        });
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function sentByFaculty(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_faculty_id');
    }

    public function enrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class);
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(Invitation::class, 'superseded_by_invitation_id');
    }

    public function supersedes(): HasOne
    {
        return $this->hasOne(Invitation::class, 'superseded_by_invitation_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->whereNull('used_at')
            ->whereNull('superseded_at')
            ->where('expires_at', '>', now());
    }

    public function generateMagicLinkUrl(): string
    {
        $this->loadMissing('course.scenario.product');

        $subdomain = $this->course->scenario->product->subdomain;
        $baseDomain = config('flexee.invitation_base_domain', 'flexee.test');
        $scheme = config('flexee.invitation_scheme', 'http');

        return "{$scheme}://{$subdomain}.{$baseDomain}/invitations/{$this->token}";
    }
}
