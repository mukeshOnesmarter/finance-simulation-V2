<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CfxFinancingImpact extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'course_id',
        'course_quarter_id',
        'acquisition_bid_id',
        'firm_id',
        'financing_method',
        'bid_amount',
        'cash_before',
        'cash_after',
        'current_debt_before',
        'current_debt_after',
        'long_term_debt_before',
        'long_term_debt_after',
        'common_equity_before',
        'common_equity_after',
        'auto_draw_amount',
        'distress_mode',
        'applied_at',
        'applied_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'bid_amount' => 'decimal:2',
            'cash_before' => 'decimal:2',
            'cash_after' => 'decimal:2',
            'current_debt_before' => 'decimal:2',
            'current_debt_after' => 'decimal:2',
            'long_term_debt_before' => 'decimal:2',
            'long_term_debt_after' => 'decimal:2',
            'common_equity_before' => 'decimal:2',
            'common_equity_after' => 'decimal:2',
            'auto_draw_amount' => 'decimal:2',
            'distress_mode' => 'boolean',
            'applied_at' => 'datetime',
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

    public function acquisitionBid(): BelongsTo
    {
        return $this->belongsTo(AcquisitionBid::class);
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }

    public function appliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by_user_id');
    }
}
