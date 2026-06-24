<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Scenario extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'code',
        'name',
        'narrative_text',
        'version',
        'engine_class_name',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function parameters(): HasMany
    {
        return $this->hasMany(ScenarioParameter::class);
    }

    public function kpiDefinitions(): HasMany
    {
        return $this->hasMany(ScenarioKpiDefinition::class);
    }

    public function decisionCategories(): HasMany
    {
        return $this->hasMany(ScenarioDecisionCategory::class);
    }
}
