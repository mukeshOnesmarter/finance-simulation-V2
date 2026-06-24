<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScenarioParameter extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'scenario_id',
        'parameter_key',
        'parameter_value',
        'data_type',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'parameter_value' => 'array',
        ];
    }

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(Scenario::class);
    }
}
