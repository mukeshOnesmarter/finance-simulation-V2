<?php

use App\Services\Cfx\CfxPhaseService;

function cfxPhaseService(): CfxPhaseService
{
    return new CfxPhaseService();
}

it('returns build for default quarters one through six', function () {
    $service = cfxPhaseService();

    foreach (range(1, 6) as $quarterNumber) {
        expect($service->getPhaseForQuarter($quarterNumber))->toBe(CfxPhaseService::PHASE_BUILD)
            ->and($service->isBuildPhase($quarterNumber))->toBeTrue();
    }
});

it('returns adversarial for default quarters seven through ten', function () {
    $service = cfxPhaseService();

    foreach (range(7, 10) as $quarterNumber) {
        expect($service->getPhaseForQuarter($quarterNumber))->toBe(CfxPhaseService::PHASE_ADVERSARIAL)
            ->and($service->isAdversarialPhase($quarterNumber))->toBeTrue();
    }
});

it('returns post bid for default quarters eleven through thirteen', function () {
    $service = cfxPhaseService();

    foreach (range(11, 13) as $quarterNumber) {
        expect($service->getPhaseForQuarter($quarterNumber))->toBe(CfxPhaseService::PHASE_POST_BID)
            ->and($service->isPostBidPhase($quarterNumber))->toBeTrue();
    }
});

it('detects only quarter six as the default final build quarter', function () {
    $service = cfxPhaseService();

    expect($service->isFinalBuildQuarter(6))->toBeTrue()
        ->and($service->isFinalAdversarialQuarter(6))->toBeFalse()
        ->and($service->isFinalPostBidQuarter(6))->toBeFalse()
        ->and($service->isFinalBuildQuarter(5))->toBeFalse();
});

it('detects only quarter ten as the default final adversarial quarter', function () {
    $service = cfxPhaseService();

    expect($service->isFinalAdversarialQuarter(10))->toBeTrue()
        ->and($service->isFinalBuildQuarter(10))->toBeFalse()
        ->and($service->isFinalPostBidQuarter(10))->toBeFalse()
        ->and($service->isFinalAdversarialQuarter(11))->toBeFalse();
});

it('detects only quarter thirteen as the default final post bid quarter', function () {
    $service = cfxPhaseService();

    expect($service->isFinalPostBidQuarter(13))->toBeTrue()
        ->and($service->isFinalBuildQuarter(13))->toBeFalse()
        ->and($service->isFinalAdversarialQuarter(13))->toBeFalse();
});

it('supports custom four four two phase durations', function () {
    $service = cfxPhaseService();
    $config = [
        'build_phase_quarters' => 4,
        'adversarial_phase_quarters' => 4,
        'post_bid_phase_quarters' => 2,
    ];

    expect($service->getPhaseForQuarter(4, $config))->toBe(CfxPhaseService::PHASE_BUILD)
        ->and($service->getPhaseForQuarter(5, $config))->toBe(CfxPhaseService::PHASE_ADVERSARIAL)
        ->and($service->getPhaseForQuarter(8, $config))->toBe(CfxPhaseService::PHASE_ADVERSARIAL)
        ->and($service->getPhaseForQuarter(9, $config))->toBe(CfxPhaseService::PHASE_POST_BID)
        ->and($service->getPhaseForQuarter(10, $config))->toBe(CfxPhaseService::PHASE_POST_BID)
        ->and($service->isFinalBuildQuarter(4, $config))->toBeTrue()
        ->and($service->isFinalAdversarialQuarter(8, $config))->toBeTrue()
        ->and($service->isFinalPostBidQuarter(10, $config))->toBeTrue()
        ->and($service->getTotalCfxQuarters($config))->toBe(10);
});

it('rejects zero and negative quarter numbers', function (int $quarterNumber) {
    expect(fn () => cfxPhaseService()->getPhaseForQuarter($quarterNumber))
        ->toThrow(InvalidArgumentException::class, 'CFX quarter number must be a positive integer.');
})->with([0, -1]);

it('rejects zero and negative phase durations', function (array $config) {
    expect(fn () => cfxPhaseService()->getTotalCfxQuarters($config))
        ->toThrow(InvalidArgumentException::class);
})->with([
    [['build_phase_quarters' => 0]],
    [['adversarial_phase_quarters' => -1]],
    [['post_bid_phase_quarters' => 0]],
]);

it('rejects quarters outside the configured simulation length', function () {
    expect(fn () => cfxPhaseService()->getPhaseForQuarter(14))
        ->toThrow(InvalidArgumentException::class, 'Quarter 14 is outside the configured CFX simulation length.');
});
