<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Organization\Http\Requests\UpdateCompanyRequest;
use App\Modules\Core\Organization\Http\Resources\CompanyResource;
use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Organization\Services\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class CompanyController extends Controller
{
    public function __construct(
        private readonly CompanyService $companyService,
    ) {
    }

    public function show(): JsonResponse
    {
        Gate::authorize('view', Company::class);

        $company = $this->companyService->current();

        return response()->json([
            'data' => $company !== null ? new CompanyResource($company) : null,
        ]);
    }

    public function update(UpdateCompanyRequest $request): JsonResponse
    {
        $existing = $this->companyService->current();
        Gate::authorize('update', [Company::class, $existing]);

        /** @var User $user */
        $user = $request->user();
        $company = $this->companyService->upsert($request->validated(), $user);

        return response()->json([
            'data' => new CompanyResource($company),
        ]);
    }
}
