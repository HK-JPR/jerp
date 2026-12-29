<?php

declare(strict_types=1);

use App\Modules\Core\Services\HealthCheckService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

afterEach(function (): void {
    Mockery::close();
});

it('returns ok from the api health endpoint against mysql', function (): void {
    expect(DB::connection()->getDriverName())->toBe('mysql');

    $response = getJson('/api/v1/health');

    $response->assertOk()
        ->assertExactJsonStructure([
            'status',
            'checks' => [
                'database',
            ],
            'timestamp',
        ])
        ->assertJson([
            'status' => 'ok',
            'checks' => [
                'database' => 'ok',
            ],
        ]);

    $timestamp = $response->json('timestamp');

    expect($timestamp)->toBeString()
        ->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/');
});

it('returns 503 when database check fails without leaking internal errors', function (): void {
    $failingDatabase = Mockery::mock(DatabaseManager::class);
    $failingDatabase->shouldReceive('connection')
        ->once()
        ->andThrow(new RuntimeException('SQLSTATE[HY000] secret-dsn-details'));

    app()->instance(HealthCheckService::class, new HealthCheckService($failingDatabase));

    $response = getJson('/api/v1/health');

    $response->assertServiceUnavailable()
        ->assertJson([
            'status' => 'error',
            'checks' => [
                'database' => 'error',
            ],
        ]);

    expect((string) $response->getContent())->not->toContain('secret-dsn-details');
});

it('returns ok from the framework up endpoint', function (): void {
    get('/up')->assertOk();
});
