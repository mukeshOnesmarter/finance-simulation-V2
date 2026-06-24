<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScenarioDecisionCategory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'scenario_id',
        'code',
        'display_name',
        'sort_order',
        'input_fields',
    ];

    protected function casts(): array
    {
        return [
            'input_fields' => 'array',
        ];
    }

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(Scenario::class);
    }

    public function courseQuarterDecisionEnablements(): HasMany
    {
        return $this->hasMany(CourseQuarterDecisionEnabled::class);
    }
}
