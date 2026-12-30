<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Settings\Http\Requests\ListSettingsRequest;
use App\Modules\Core\Settings\Http\Requests\SaveSettingRequest;
use App\Modules\Core\Settings\Models\Setting;
use App\Modules\Core\Settings\Services\SettingService;
use App\Support\India\FinancialYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class SettingController extends Controller
{
    public function __construct(
        private readonly SettingService $settingService,
    ) {
    }

    public function index(ListSettingsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Setting::class);

        $validated = $request->validated();
        $asOf = isset($validated['as_of']) && is_string($validated['as_of']) ? $validated['as_of'] : null;
        $locationId = isset($validated['location_id']) ? (int) $validated['location_id'] : null;

        $payload = $this->settingService->listWithHistory($asOf, $locationId);
        $locations = Location::query()
            ->select(['id', 'code', 'name', 'is_active'])
            ->orderBy('code')
            ->get();

        $startMonth = (int) (Company::query()->value('financial_year_start_month') ?? FinancialYear::DEFAULT_START_MONTH);

        return response()->json([
            'data' => $payload,
            'meta' => [
                'locations' => $locations,
                'current_fin_year' => FinancialYear::current($startMonth),
            ],
        ]);
    }

    /**
     * Lightweight endpoint for any authenticated user to read effective non-secret flags & module switches.
     */
    public function effective(Request $request): JsonResponse
    {
        $locationParam = $request->query('location_id');
        $locationId = is_numeric($locationParam) ? (int) $locationParam : null;
        $asOfParam = $request->query('as_of');
        $asOf = is_string($asOfParam) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOfParam) === 1
            ? $asOfParam
            : null;

        $map = $this->settingService->effectiveMap($asOf, $locationId);
        $values = [];
        foreach ($map as $key => $entry) {
            $values[$key] = $entry['value'];
        }

        return response()->json([
            'data' => [
                'values' => $values,
                'modules' => $this->settingService->moduleFlags($asOf),
            ],
        ]);
    }

    public function update(SaveSettingRequest $request): JsonResponse
    {
        Gate::authorize('update', Setting::class);

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $locationId = isset($validated['location_id'])
            ? (int) $validated['location_id']
            : null;

        $saved = $this->settingService->save(
            key: (string) $validated['key'],
            rawValue: $validated['value'],
            effectiveFrom: (string) $validated['effective_from'],
            locationId: $locationId,
            actor: $user,
        );

        return response()->json([
            'data' => [
                'id' => $saved->id,
                'key' => $saved->key,
                'location_id' => $saved->location_id,
                'value' => $saved->unwrapValue(),
                'effective_from' => $saved->effective_from->format('Y-m-d'),
                'updated_at' => $saved->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            ],
        ]);
    }
}
