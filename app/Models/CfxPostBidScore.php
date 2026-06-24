<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CfxPostBidScore extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'course_id',
        'course_quarter_id',
        'firm_id',
        'operational_score',
        'capital_structure_score',
        'composite_score',
        'current_ratio_score',
        'debt_to_equity_score',
        'interest_coverage_score',
        'operating_margin_score',
        'cash_coverage_score',
        'score_inputs',
        'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'operational_score' => 'decimal:4',
            'capital_structure_score' => 'decimal:4',
            'composite_score' => 'decimal:4',
            'current_ratio_score' => 'decimal:4',
            'debt_to_equity_score' => 'decimal:4',
            'interest_coverage_score' => 'decimal:4',
            'operating_margin_score' => 'decimal:4',
            'cash_coverage_score' => 'decimal:4',
            'score_inputs' => 'array',
            'computed_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function courseQuarter(): BelongsTo
    {
        return $this->belongsTo(CourseQuarter::class);
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }
}
