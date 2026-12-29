<?php

declare(strict_types=1);

namespace App\Modules\Core\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Throwable;

class HealthCheckService
{
    public function __construct(
        private readonly DatabaseManager $database,
    ) {
    }

    /**
     * Check runtime dependencies and return the current application health status.
     *
     * @return array{
     *     status: 'ok'|'error',
     *     checks: array{database: 'ok'|'error'},
     *     timestamp: string,
     * }
     */
    public function check(): array
    {
        $databaseOk = $this->checkDatabase();

        return [
            'status' => $databaseOk ? 'ok' : 'error',
            'checks' => [
                'database' => $databaseOk ? 'ok' : 'error',
            ],
            'timestamp' => CarbonImmutable::now('UTC')->toIso8601ZuluString(),
        ];
    }

    private function checkDatabase(): bool
    {
        try {
            $this->database->connection()->select('SELECT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
