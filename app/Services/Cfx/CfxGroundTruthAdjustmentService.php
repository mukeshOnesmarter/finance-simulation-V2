<?php

namespace App\Services\Cfx;

use App\Models\IntrinsicValuation;
use App\Models\User;
use InvalidArgumentException;

class CfxGroundTruthAdjustmentService
{
    private const MIN_RATIONALE_LENGTH = 50;
    private const NO_ADJUSTMENT_RATIONALE = 'No adjustment';

    public function applyAdjustment(
        IntrinsicValuation $valuation,
        float $adjustmentAmount,
        ?string $rationale,
        ?User $actor = null,
    ): IntrinsicValuation {
        $this->assertCanAdjust($valuation);

        $baselineValue = (float) $valuation->baseline_value;
        $adjustedValue = $baselineValue + $adjustmentAmount;

        if ($adjustedValue < 0) {
            throw new InvalidArgumentException('Adjusted ground truth value cannot be negative.');
        }

        $normalizedRationale = $this->normalizeRationale($adjustmentAmount, $rationale);

        $valuation->forceFill([
            'faculty_adjustment_amount' => round($adjustmentAmount, 2),
            'faculty_adjustment_rationale' => $normalizedRationale,
            'adjusted_value' => round($adjustedValue, 2),
            'adjusted_at' => now(),
            'adjusted_by_user_id' => $actor?->id,
        ])->save();

        return $valuation->refresh();
    }

    public function clearAdjustment(IntrinsicValuation $valuation, ?User $actor = null): IntrinsicValuation
    {
        return $this->applyAdjustment($valuation, 0.0, self::NO_ADJUSTMENT_RATIONALE, $actor);
    }

    public function getGroundTruthValue(IntrinsicValuation $valuation): float
    {
        return (float) ($valuation->adjusted_value ?? $valuation->baseline_value);
    }

    public function assertCanAdjust(IntrinsicValuation $valuation): void
    {
        // L2-08A has no scoring lock state yet. Future scoring/publication slices can add that gate here.
    }

    private function normalizeRationale(float $adjustmentAmount, ?string $rationale): string
    {
        if (abs($adjustmentAmount) < PHP_FLOAT_EPSILON) {
            return self::NO_ADJUSTMENT_RATIONALE;
        }

        $normalized = trim((string) $rationale);

        if ($normalized === '') {
            throw new InvalidArgumentException('Faculty adjustment rationale is required for non-zero adjustments.');
        }

        if (mb_strlen($normalized) < self::MIN_RATIONALE_LENGTH) {
            throw new InvalidArgumentException('Faculty adjustment rationale must be at least 50 characters.');
        }

        return $normalized;
    }
}
