<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Access\Cost\CostFieldRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CostFieldRegistryController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        $definition = CostFieldRegistry::definition();

        return response()->json([
            'data' => [
                'permissions' => [
                    CostFieldRegistry::PERMISSION_COST => CostFieldRegistry::canViewCost($user),
                    CostFieldRegistry::PERMISSION_MARGIN => CostFieldRegistry::canViewMargin($user),
                ],
                'global' => $definition['global'],
                'entities' => $definition['entities'],
            ],
        ]);
    }
}
