<?php

namespace App\Services\Cfx;

use InvalidArgumentException;

class CfxPhaseService
{
    public const DEFAULT_BUILD_PHASE_QUARTERS = 6;
    public const DEFAULT_ADVERSARIAL_PHASE_QUARTERS = 4;
    public const DEFAULT_POST_BID_PHASE_QUARTERS = 3;

    public const PHASE_BUILD = 'build';
    public const PHASE_ADVERSARIAL = 'adversarial';
    public const PHASE_POST_BID = 'post_bid';

    /**
     * @param array{
     *     build_phase_quarters?: int,
     *     adversarial_phase_quarters?: int,
     *     post_bid_phase_quarters?: int
     * } $config
     */
    public function getPhaseForQuarter(int $quarterNumber, array $config = []): string
    {
        $this->validateQuarterNumber($quarterNumber);

        $durations = $this->durations($config);

        if ($quarterNumber <= $durations['build']) {
            return self::PHASE_BUILD;
        }

        if ($quarterNumber <= $durations['build'] + $durations['adversarial']) {
            return self::PHASE_ADVERSARIAL;
        }

        if ($quarterNumber <= $this->getTotalCfxQuarters($config)) {
            return self::PHASE_POST_BID;
        }

        throw new InvalidArgumentException("Quarter {$quarterNumber} is outside the configured CFX simulation length.");
    }

    public function isBuildPhase(int $quarterNumber, array $config = []): bool
    {
        return $this->getPhaseForQuarter($quarterNumber, $config) === self::PHASE_BUILD;
    }

    public function isAdversarialPhase(int $quarterNumber, array $config = []): bool
    {
        return $this->getPhaseForQuarter($quarterNumber, $config) === self::PHASE_ADVERSARIAL;
    }

    public function isPostBidPhase(int $quarterNumber, array $config = []): bool
    {
        return $this->getPhaseForQuarter($quarterNumber, $config) === self::PHASE_POST_BID;
    }

    public function isFinalBuildQuarter(int $quarterNumber, array $config = []): bool
    {
        $this->validateQuarterNumber($quarterNumber);

        return $quarterNumber === $this->durations($config)['build'];
    }

    public function isFinalAdversarialQuarter(int $quarterNumber, array $config = []): bool
    {
        $this->validateQuarterNumber($quarterNumber);

        $durations = $this->durations($config);

        return $quarterNumber === $durations['build'] + $durations['adversarial'];
    }

    public function isFinalPostBidQuarter(int $quarterNumber, array $config = []): bool
    {
        $this->validateQuarterNumber($quarterNumber);

        return $quarterNumber === $this->getTotalCfxQuarters($config);
    }

    public function getTotalCfxQuarters(array $config = []): int
    {
        $durations = $this->durations($config);

        return $durations['build'] + $durations['adversarial'] + $durations['post_bid'];
    }

    /**
     * @return array{build: int, adversarial: int, post_bid: int}
     */
    private function durations(array $config): array
    {
        $durations = [
            'build' => $config['build_phase_quarters'] ?? self::DEFAULT_BUILD_PHASE_QUARTERS,
            'adversarial' => $config['adversarial_phase_quarters'] ?? self::DEFAULT_ADVERSARIAL_PHASE_QUARTERS,
            'post_bid' => $config['post_bid_phase_quarters'] ?? self::DEFAULT_POST_BID_PHASE_QUARTERS,
        ];

        foreach ($durations as $phase => $duration) {
            if (! is_int($duration) || $duration < 1) {
                throw new InvalidArgumentException("CFX {$phase} phase duration must be a positive integer.");
            }
        }

        return $durations;
    }

    private function validateQuarterNumber(int $quarterNumber): void
    {
        if ($quarterNumber < 1) {
            throw new InvalidArgumentException('CFX quarter number must be a positive integer.');
        }
    }
}
