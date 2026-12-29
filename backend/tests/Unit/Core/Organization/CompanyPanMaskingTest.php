<?php

declare(strict_types=1);

use App\Modules\Core\Organization\Models\Company;

it('masks valid PAN values without leaking middle digits', function (): void {
    expect(Company::maskPan('AABCA1234F'))->toBe('AABCA****F')
        ->and(Company::maskPan(' aabca1234f '))->toBe('AABCA****F');
});

it('handles null, empty, and short values safely', function (): void {
    expect(Company::maskPan(null))->toBeNull()
        ->and(Company::maskPan(''))->toBeNull()
        ->and(Company::maskPan('ABCD'))->toBe('****')
        ->and(Company::maskPan('ABCDE'))->toBe('A***E');
});
