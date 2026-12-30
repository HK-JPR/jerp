<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Access\Models\Role;
use App\Modules\Core\Access\Support\PermissionRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class PermissionRegistryController extends Controller
{
    public function __invoke(): JsonResponse
    {
        Gate::authorize('viewAny', Role::class);

        return response()->json([
            'data' => PermissionRegistry::definition(),
        ]);
    }
}
