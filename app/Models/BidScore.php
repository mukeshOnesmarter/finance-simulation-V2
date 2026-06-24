<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BidScore extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'bid_id',
        'proximity_score',
        'reasoning_quality_score',
        'composite_score',
        'proximity_weight',
        'reasoning_weight',
        'reasoning_grades_by_section',
        'graded_at',
        'graded_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'proximity_score' => 'decimal:4',
            'reasoning_quality_score' => 'decimal:4',
            'composite_score' => 'decimal:4',
            'proximity_weight' => 'decimal:4',
            'reasoning_weight' => 'decimal:4',
            'reasoning_grades_by_section' => 'array',
            'graded_at' => 'datetime',
        ];
    }

    public function bid(): BelongsTo
    {
        return $this->belongsTo(AcquisitionBid::class, 'bid_id');
    }

    public function gradedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by_user_id');
    }
}
