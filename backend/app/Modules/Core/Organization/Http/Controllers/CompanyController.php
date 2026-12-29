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

        $company = $this->companyService->get();

        return response()->json([
            'data' => new CompanyResource($company),
        ]);
    }

    public function update(UpdateCompanyRequest $request): JsonResponse
    {
        Gate::authorize('update', Company::class);

        /** @var User $actor */
        $actor = $request->user();

        $company = $this->companyService->update(
            $request->validated(),
            $request->integer('version'),
            $actor,
        );

        return response()->json([
            'data' => new CompanyResource($company),
        ]);
    }
}
