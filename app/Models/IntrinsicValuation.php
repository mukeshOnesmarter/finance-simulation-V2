<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntrinsicValuation extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'course_id',
        'target_firm_id',
        'baseline_value',
        'faculty_adjustment_amount',
        'faculty_adjustment_rationale',
        'adjusted_value',
        'dcf_inputs_snapshot',
        'computed_at',
        'adjusted_at',
        'adjusted_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'baseline_value' => 'decimal:2',
            'faculty_adjustment_amount' => 'decimal:2',
            'adjusted_value' => 'decimal:2',
            'dcf_inputs_snapshot' => 'array',
            'computed_at' => 'datetime',
            'adjusted_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function targetFirm(): BelongsTo
    {
        return $this->belongsTo(Firm::class, 'target_firm_id');
    }

    public function adjustedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by_user_id');
    }
}
