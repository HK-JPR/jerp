<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\India\GstStateCodes;
use Illuminate\Http\JsonResponse;

final class GstStateController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => GstStateCodes::all(),
        ]);
    }
}
