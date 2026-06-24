<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScenarioKpiDefinition extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'scenario_id',
        'code',
        'display_name',
        'balanced_scorecard_category',
        'calculation_formula',
        'display_format',
        'weight_in_composite',
        'sort_order',
        'tooltip_text',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'weight_in_composite' => 'decimal:4',
        ];
    }

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(Scenario::class);
    }
}
