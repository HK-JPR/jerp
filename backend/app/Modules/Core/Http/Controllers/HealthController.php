<?php

declare(strict_types=1);

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\HealthCheckService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class HealthController extends Controller
{
    public function __construct(
        private readonly HealthCheckService $healthCheck,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        $report = $this->healthCheck->check();
        $statusCode = $report['status'] === 'ok'
            ? Response::HTTP_OK
            : Response::HTTP_SERVICE_UNAVAILABLE;

        return response()->json($report, $statusCode);
    }
}
