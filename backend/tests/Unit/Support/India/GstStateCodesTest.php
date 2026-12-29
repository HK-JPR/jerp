<?php

declare(strict_types=1);

use App\Support\India\GstStateCodes;

it('contains standard Indian GST state codes including Maharashtra and Rajasthan', function (): void {
    expect(GstStateCodes::isValid('27'))->toBeTrue()
        ->and(GstStateCodes::label('27'))->toBe('Maharashtra')
        ->and(GstStateCodes::isValid('08'))->toBeTrue()
        ->and(GstStateCodes::label('08'))->toBe('Rajasthan')
        ->and(GstStateCodes::isValid('97'))->toBeTrue()
        ->and(GstStateCodes::label('97'))->toBe('Other Territory');
});

it('rejects non-GST state codes and returns null label', function (): void {
    expect(GstStateCodes::isValid('MH'))->toBeFalse()
        ->and(GstStateCodes::isValid('99'))->toBeFalse()
        ->and(GstStateCodes::isValid('28'))->toBeFalse()
        ->and(GstStateCodes::label('MH'))->toBeNull()
        ->and(GstStateCodes::label(null))->toBeNull();
});

it('returns structured list with string code and name keys', function (): void {
    $all = GstStateCodes::all();

    expect($all)->not->toBeEmpty()
        ->and($all[0])->toHaveKeys(['code', 'name'])
        ->and($all[0]['code'])->toBe('01')
        ->and(count($all))->toBe(count(GstStateCodes::codes()));
});
