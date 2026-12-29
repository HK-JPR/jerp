<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Organization\Support\GstStateCodes;
use Illuminate\Http\JsonResponse;

final class StateCodeController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => GstStateCodes::options(),
        ]);
    }
}
