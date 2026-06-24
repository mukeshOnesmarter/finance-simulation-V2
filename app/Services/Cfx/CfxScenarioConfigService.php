<?php

namespace App\Services\Cfx;

use App\Models\Scenario;
use App\Models\ScenarioParameter;
use InvalidArgumentException;

class CfxScenarioConfigService
{
    private const WEIGHT_TOLERANCE = 0.001;
    private const SCENARIO_PARAMETER_KEY = 'cfx_config';

    public const PRODUCT_VARIANT_CF = 'cf';
    public const PRODUCT_VARIANT_CFX = 'cfx';

    /**
     * @return array<string, bool|float|int|string>
     */
    public function defaults(): array
    {
        return [
            'product_variant' => self::PRODUCT_VARIANT_CF,
            'build_phase_quarters' => CfxPhaseService::DEFAULT_BUILD_PHASE_QUARTERS,
            'adversarial_phase_quarters' => CfxPhaseService::DEFAULT_ADVERSARIAL_PHASE_QUARTERS,
            'post_bid_phase_quarters' => CfxPhaseService::DEFAULT_POST_BID_PHASE_QUARTERS,
            'dcf_projection_horizon_quarters' => 20,
            'dcf_wacc_annual' => 0.10,
            'dcf_terminal_growth_rate_annual' => 0.025,
            'dcf_wacc_tied_to_credit_tier' => false,
            'adversarial_proximity_weight' => 0.40,
            'adversarial_reasoning_weight' => 0.60,
            'postbid_operational_weight' => 0.60,
            'postbid_capital_structure_weight' => 0.40,
            'overall_build_weight' => 0.30,
            'overall_adversarial_weight' => 0.40,
            'overall_postbid_weight' => 0.30,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function normalize(array $config): array
    {
        $normalized = array_replace($this->defaults(), $config);

        if (is_string($normalized['product_variant'])) {
            $normalized['product_variant'] = strtolower($normalized['product_variant']);
        }

        foreach ([
            'build_phase_quarters',
            'adversarial_phase_quarters',
            'post_bid_phase_quarters',
            'dcf_projection_horizon_quarters',
        ] as $key) {
            if (is_string($normalized[$key]) && ctype_digit($normalized[$key])) {
                $normalized[$key] = (int) $normalized[$key];
            }
        }

        foreach ($this->numericKeys() as $key) {
            if (is_string($normalized[$key]) && is_numeric($normalized[$key])) {
                $normalized[$key] = (float) $normalized[$key];
            }
        }

        return $normalized;
    }

    /**
     * @return array<string, string>
     */
    public function validate(array $config): array
    {
        $config = $this->normalize($config);
        $errors = [];

        if (! in_array($config['product_variant'], [self::PRODUCT_VARIANT_CF, self::PRODUCT_VARIANT_CFX], true)) {
            $errors['product_variant'] = 'Product variant must be cf or cfx.';
        }

        $this->validatePositiveInteger($config, 'build_phase_quarters', $errors);

        if ($config['product_variant'] === self::PRODUCT_VARIANT_CFX) {
            $this->validatePositiveInteger($config, 'adversarial_phase_quarters', $errors);
            $this->validatePositiveInteger($config, 'post_bid_phase_quarters', $errors);
        }

        $this->validateIntegerRange($config, 'dcf_projection_horizon_quarters', 8, 40, $errors);
        $this->validateNumericRange($config, 'dcf_wacc_annual', 0.06, 0.20, $errors);
        $this->validateNumericRange($config, 'dcf_terminal_growth_rate_annual', 0.0, 0.04, $errors);

        if (! is_bool($config['dcf_wacc_tied_to_credit_tier'])) {
            $errors['dcf_wacc_tied_to_credit_tier'] = 'DCF WACC tied to credit tier must be boolean.';
        }

        $this->validateWeightGroup($config, [
            'adversarial_proximity_weight',
            'adversarial_reasoning_weight',
        ], 'adversarial_weights', $errors);

        $this->validateWeightGroup($config, [
            'postbid_operational_weight',
            'postbid_capital_structure_weight',
        ], 'postbid_weights', $errors);

        $this->validateWeightGroup($config, [
            'overall_build_weight',
            'overall_adversarial_weight',
            'overall_postbid_weight',
        ], 'overall_weights', $errors);

        return $errors;
    }

    /**
     * @return array<string, mixed>
     */
    public function validateOrFail(array $config): array
    {
        $errors = $this->validate($config);

        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        return $this->normalize($config);
    }

    /**
     * @return array{build_phase_quarters: int, adversarial_phase_quarters: int, post_bid_phase_quarters: int}
     */
    public function getPhaseConfig(array $config): array
    {
        $config = $this->validateOrFail($config);

        return [
            'build_phase_quarters' => $config['build_phase_quarters'],
            'adversarial_phase_quarters' => $config['adversarial_phase_quarters'],
            'post_bid_phase_quarters' => $config['post_bid_phase_quarters'],
        ];
    }

    public function isCfx(array $config): bool
    {
        return $this->normalize($config)['product_variant'] === self::PRODUCT_VARIANT_CFX;
    }

    public function isCf(array $config): bool
    {
        return $this->normalize($config)['product_variant'] === self::PRODUCT_VARIANT_CF;
    }

    /**
     * @return array<string, mixed>
     */
    public function fromScenario(Scenario $scenario): array
    {
        $storedConfig = $this->parameterForScenario($scenario)?->parameter_value;

        return $this->normalize(is_array($storedConfig) ? $storedConfig : []);
    }

    public function persistForScenario(Scenario $scenario, array $config): Scenario
    {
        $normalizedConfig = $this->validateOrFail($config);

        ScenarioParameter::query()->updateOrCreate(
            [
                'scenario_id' => $scenario->id,
                'parameter_key' => self::SCENARIO_PARAMETER_KEY,
            ],
            [
                'parameter_value' => $normalizedConfig,
                'data_type' => 'json',
                'description' => 'CFX scenario configuration.',
            ],
        );

        return $scenario->refresh();
    }

    public function getProductVariantForScenario(Scenario $scenario): string
    {
        return $this->fromScenario($scenario)['product_variant'];
    }

    /**
     * @return array{build_phase_quarters: int, adversarial_phase_quarters: int, post_bid_phase_quarters: int}
     */
    public function getPhaseConfigForScenario(Scenario $scenario): array
    {
        return $this->getPhaseConfig($this->fromScenario($scenario));
    }

    /**
     * @return array<int, string>
     */
    private function numericKeys(): array
    {
        return [
            'dcf_wacc_annual',
            'dcf_terminal_growth_rate_annual',
            'adversarial_proximity_weight',
            'adversarial_reasoning_weight',
            'postbid_operational_weight',
            'postbid_capital_structure_weight',
            'overall_build_weight',
            'overall_adversarial_weight',
            'overall_postbid_weight',
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, string> $errors
     */
    private function validatePositiveInteger(array $config, string $key, array &$errors): void
    {
        if (! is_int($config[$key]) || $config[$key] < 1) {
            $errors[$key] = "{$key} must be a positive integer.";
        }
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, string> $errors
     */
    private function validateIntegerRange(array $config, string $key, int $min, int $max, array &$errors): void
    {
        if (! is_int($config[$key]) || $config[$key] < $min || $config[$key] > $max) {
            $errors[$key] = "{$key} must be an integer between {$min} and {$max}.";
        }
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, string> $errors
     */
    private function validateNumericRange(array $config, string $key, float $min, float $max, array &$errors): void
    {
        if (! is_numeric($config[$key]) || $config[$key] < $min || $config[$key] > $max) {
            $errors[$key] = "{$key} must be numeric between {$min} and {$max}.";
        }
    }

    /**
     * @param array<string, mixed> $config
     * @param array<int, string> $keys
     * @param array<string, string> $errors
     */
    private function validateWeightGroup(array $config, array $keys, string $groupKey, array &$errors): void
    {
        $sum = 0.0;

        foreach ($keys as $key) {
            if (! is_numeric($config[$key]) || $config[$key] < 0 || $config[$key] > 1) {
                $errors[$key] = "{$key} must be numeric between 0 and 1.";

                continue;
            }

            $sum += (float) $config[$key];
        }

        if (! $this->equalsOneWithinTolerance($sum)) {
            $errors[$groupKey] = "{$groupKey} must sum to 1.0.";
        }
    }

    private function equalsOneWithinTolerance(float $sum): bool
    {
        return abs($sum - 1.0) <= self::WEIGHT_TOLERANCE + PHP_FLOAT_EPSILON;
    }

    private function parameterForScenario(Scenario $scenario): ?ScenarioParameter
    {
        return ScenarioParameter::query()
            ->where('scenario_id', $scenario->id)
            ->where('parameter_key', self::SCENARIO_PARAMETER_KEY)
            ->first();
    }
}
