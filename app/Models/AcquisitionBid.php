<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AcquisitionBid extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'course_id',
        'bidding_firm_id',
        'target_firm_id',
        'bid_amount',
        'financing_method',
        'reasoning_weakness_signals',
        'reasoning_hidden_value',
        'reasoning_accounting_elections',
        'reasoning_valuation_method',
        'submitted_at',
        'submitted_by_user_id',
        'locked_at',
    ];

    protected function casts(): array
    {
        return [
            'bid_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function biddingFirm(): BelongsTo
    {
        return $this->belongsTo(Firm::class, 'bidding_firm_id');
    }

    public function targetFirm(): BelongsTo
    {
        return $this->belongsTo(Firm::class, 'target_firm_id');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function score(): HasOne
    {
        return $this->hasOne(BidScore::class, 'bid_id');
    }
}
