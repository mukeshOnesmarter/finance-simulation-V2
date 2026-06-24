<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseQuarterDecisionEnabled extends Model
{
    use HasFactory;

    /**
     * The read_only flag is reserved for visible-but-not-editable decision categories:
     * prior-quarter context, training defaults, or faculty-staged categories.
     */

    protected $table = 'course_quarter_decisions_enabled';

    protected $fillable = [
        'course_id',
        'quarter_number',
        'scenario_decision_category_id',
        'enabled',
        'read_only',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'read_only' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CourseQuarterDecisionEnabled $enablement): void {
            $enablement->enabled ??= true;
            $enablement->read_only ??= false;
        });
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function scenarioDecisionCategory(): BelongsTo
    {
        return $this->belongsTo(ScenarioDecisionCategory::class);
    }
}
