<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CfxOverallScore extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'course_id',
        'firm_id',
        'build_score',
        'adversarial_score',
        'post_bid_score',
        'overall_score',
        'build_weight',
        'adversarial_weight',
        'post_bid_weight',
        'score_inputs',
        'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'build_score' => 'decimal:4',
            'adversarial_score' => 'decimal:4',
            'post_bid_score' => 'decimal:4',
            'overall_score' => 'decimal:4',
            'build_weight' => 'decimal:4',
            'adversarial_weight' => 'decimal:4',
            'post_bid_weight' => 'decimal:4',
            'score_inputs' => 'array',
            'computed_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }
}
