<?php

declare(strict_types=1);

use App\Modules\Core\Access\Scope\ScopeContext;
use App\Support\Exceptions\ApiException;

it('checks allowed pairs and active pair narrowing accurately', function (): void {
    $ctx = new ScopeContext(
        userId: 7,
        allowedPairs: [
            ['location_id' => 1, 'department_id' => 10],
            ['location_id' => 2, 'department_id' => 20],
        ],
        activeLocationId: 1,
        activeDepartmentId: 10,
    );

    expect($ctx->hasActivePair())->toBeTrue()
        ->and($ctx->contains(1, 10))->toBeTrue()
        ->and($ctx->contains(2, 20))->toBeTrue()
        ->and($ctx->contains(1, 20))->toBeFalse()
        ->and($ctx->allowsActive(1, 10))->toBeTrue()
        ->and($ctx->allowsActive(2, 20))->toBeFalse();

    $cleared = $ctx->withActivePair(null, null);
    expect($cleared->hasActivePair())->toBeFalse()
        ->and($cleared->allowsActive(2, 20))->toBeTrue();

    // Switching to a disallowed pair clears active selection rather than widening scope.
    $rejected = $ctx->withActivePair(99, 99);
    expect($rejected->hasActivePair())->toBeFalse()
        ->and($rejected->contains(99, 99))->toBeFalse();
});

it('serializes minimal identity fields and rejects out-of-scope assertions with 404', function (): void {
    $ctx = new ScopeContext(
        userId: 5,
        allowedPairs: [['location_id' => 3, 'department_id' => 4]],
        activeLocationId: 3,
        activeDepartmentId: 4,
    );

    expect($ctx->toArray())->toBe([
        'user_id' => 5,
        'active_location_id' => 3,
        'active_department_id' => 4,
    ]);

    $ctx->assertPairInScope(3, 4);

    try {
        $ctx->assertPairInScope(9, 4, 'Not available in your locations');
        $this->fail('Expected ApiException to be thrown for out-of-scope pair.');
    } catch (ApiException $exception) {
        expect($exception->statusCode)->toBe(404)
            ->and($exception->errorCode)->toBe('NOT_FOUND')
            ->and($exception->getMessage())->toBe('Not available in your locations');
    }
});

it('denies all pairs when userId is invalid', function (): void {
    $ctx = new ScopeContext(
        userId: 0,
        allowedPairs: [['location_id' => 1, 'department_id' => 1]],
    );

    expect($ctx->contains(1, 1))->toBeFalse();
});
