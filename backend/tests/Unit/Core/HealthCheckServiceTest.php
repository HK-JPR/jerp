<?php

declare(strict_types=1);

use App\Modules\Core\Services\HealthCheckService;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    Mockery::close();
});

it('returns ok status and utc timestamp when the database query succeeds', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-26T09:15:30Z'));

    $connection = Mockery::mock(ConnectionInterface::class);
    $connection->shouldReceive('select')
        ->once()
        ->with('SELECT 1')
        ->andReturn([(object) ['1' => 1]]);

    $database = Mockery::mock(DatabaseManager::class);
    $database->shouldReceive('connection')
        ->once()
        ->andReturn($connection);

    $service = new HealthCheckService($database);

    expect($service->check())->toBe([
        'status' => 'ok',
        'checks' => [
            'database' => 'ok',
        ],
        'timestamp' => '2026-12-26T09:15:30Z',
    ]);
});

it('returns error status when the database connection throws', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-26T09:15:30Z'));

    $database = Mockery::mock(DatabaseManager::class);
    $database->shouldReceive('connection')
        ->once()
        ->andThrow(new RuntimeException('Database unavailable'));

    $service = new HealthCheckService($database);

    expect($service->check())->toBe([
        'status' => 'error',
        'checks' => [
            'database' => 'error',
        ],
        'timestamp' => '2026-12-26T09:15:30Z',
    ]);
});
