<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FirmQuarterDecision extends Model
{
    use HasFactory, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'course_quarter_id',
        'firm_id',
        'category',
        'decisions',
        'submitted_at',
        'submitted_by_user_id',
        'locked_at',
    ];

    protected function casts(): array
    {
        return [
            'decisions' => 'array',
            'submitted_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    public function courseQuarter(): BelongsTo
    {
        return $this->belongsTo(CourseQuarter::class);
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }
}
