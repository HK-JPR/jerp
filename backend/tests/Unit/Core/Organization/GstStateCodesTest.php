<?php

declare(strict_types=1);

use App\Modules\Core\Organization\Support\GstStateCodes;

it('validates official GST state codes', function (): void {
    expect(GstStateCodes::isValid('27'))->toBeTrue()
        ->and(GstStateCodes::isValid('08'))->toBeTrue()
        ->and(GstStateCodes::isValid('97'))->toBeTrue()
        ->and(GstStateCodes::isValid('00'))->toBeFalse()
        ->and(GstStateCodes::isValid('MH'))->toBeFalse()
        ->and(GstStateCodes::isValid('99'))->toBeFalse();
});

it('matches GSTIN prefix against state code', function (): void {
    expect(GstStateCodes::gstinMatchesState('27AABCA1234F1Z5', '27'))->toBeTrue()
        ->and(GstStateCodes::gstinMatchesState('08AABCA1234F1Z5', '27'))->toBeFalse()
        ->and(GstStateCodes::gstinMatchesState('2', '27'))->toBeFalse();
});

it('returns options with code and name', function (): void {
    $options = GstStateCodes::options();

    expect($options)->not->toBeEmpty()
        ->and($options)->toContain(['code' => '27', 'name' => 'Maharashtra'])
        ->and(GstStateCodes::nameFor('08'))->toBe('Rajasthan')
        ->and(GstStateCodes::nameFor('XX'))->toBeNull();
});
