<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Settings\Models\Setting;
use App\Modules\Core\Settings\Support\SettingRegistry;
use App\Support\Exceptions\ApiException;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SettingService
{
    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * Resolve the effective value of a single setting key as of a date and optional location.
     */
    public function getValue(
        string $key,
        DateTimeInterface|string|null $asOf = null,
        ?int $locationId = null,
    ): string|bool {
        $resolved = $this->resolve($key, $asOf, $locationId);

        return $resolved['value'];
    }

    /**
     * @return array{key: string, value: string|bool, source: 'location'|'company'|'default', effective_from: string|null, location_id: int|null}
     */
    public function resolve(
        string $key,
        DateTimeInterface|string|null $asOf = null,
        ?int $locationId = null,
    ): array {
        $definition = SettingRegistry::getOrFail($key);
        $asOfDate = $this->normalizeAsOfDate($asOf);

        if ($locationId !== null && $definition['allow_location_override']) {
            $locationRow = Setting::query()
                ->where('key', $key)
                ->where('location_id', $locationId)
                ->whereDate('effective_from', '<=', $asOfDate)
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($locationRow !== null) {
                return [
                    'key' => $key,
                    'value' => $locationRow->unwrapValue(),
                    'source' => 'location',
                    'effective_from' => $locationRow->effective_from->format('Y-m-d'),
                    'location_id' => $locationRow->location_id,
                ];
            }
        }

        $companyRow = Setting::query()
            ->where('key', $key)
            ->whereNull('location_id')
            ->whereDate('effective_from', '<=', $asOfDate)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if ($companyRow !== null) {
            return [
                'key' => $key,
                'value' => $companyRow->unwrapValue(),
                'source' => 'company',
                'effective_from' => $companyRow->effective_from->format('Y-m-d'),
                'location_id' => null,
            ];
        }

        return [
            'key' => $key,
            'value' => $definition['default'],
            'source' => 'default',
            'effective_from' => null,
            'location_id' => null,
        ];
    }

    /**
     * Resolve all registered settings into a flat effective map.
     *
     * @return array<string, array{value: string|bool, source: 'location'|'company'|'default', effective_from: string|null, location_id: int|null}>
     */
    public function effectiveMap(
        DateTimeInterface|string|null $asOf = null,
        ?int $locationId = null,
    ): array {
        $asOfDate = $this->normalizeAsOfDate($asOf);
        $rows = Setting::query()
            ->whereDate('effective_from', '<=', $asOfDate)
            ->where(static function ($query) use ($locationId): void {
                $query->whereNull('location_id');
                if ($locationId !== null) {
                    $query->orWhere('location_id', $locationId);
                }
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();

        /** @var Collection<string, Collection<int, Setting>> $byKey */
        $byKey = $rows->groupBy('key');
        $map = [];

        foreach (SettingRegistry::all() as $definition) {
            $key = $definition['key'];
            $keyRows = $byKey->get($key, collect());

            $resolved = null;
            if ($locationId !== null && $definition['allow_location_override']) {
                $resolved = $keyRows->first(
                    static fn (Setting $row): bool => $row->location_id === $locationId,
                );
            }

            if ($resolved !== null) {
                $map[$key] = [
                    'value' => $resolved->unwrapValue(),
                    'source' => 'location',
                    'effective_from' => $resolved->effective_from->format('Y-m-d'),
                    'location_id' => $resolved->location_id,
                ];

                continue;
            }

            $companyRow = $keyRows->first(
                static fn (Setting $row): bool => $row->location_id === null,
            );

            if ($companyRow !== null) {
                $map[$key] = [
                    'value' => $companyRow->unwrapValue(),
                    'source' => 'company',
                    'effective_from' => $companyRow->effective_from->format('Y-m-d'),
                    'location_id' => null,
                ];

                continue;
            }

            $map[$key] = [
                'value' => $definition['default'],
                'source' => 'default',
                'effective_from' => null,
                'location_id' => null,
            ];
        }

        return $map;
    }

    /**
     * Return full registry metadata, effective values, and dated history rows for the settings screen.
     *
     * @return array{
     *     as_of: string,
     *     location_id: int|null,
     *     groups: list<array{key: string, label: string, description: string}>,
     *     settings: list<array<string, mixed>>
     * }
     */
    public function listWithHistory(?string $asOf = null, ?int $locationId = null): array
    {
        $asOfDate = $this->normalizeAsOfDate($asOf);
        $effective = $this->effectiveMap($asOfDate, $locationId);

        $allHistory = Setting::query()
            ->with('location:id,code,name')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->groupBy('key');

        $items = [];
        foreach (SettingRegistry::all() as $definition) {
            $key = $definition['key'];
            $resolved = $effective[$key];

            $history = $allHistory->get($key, collect())
                ->map(static fn (Setting $row): array => [
                    'id' => $row->id,
                    'location_id' => $row->location_id,
                    'location_code' => $row->location?->code,
                    'location_name' => $row->location?->name,
                    'value' => $row->unwrapValue(),
                    'effective_from' => $row->effective_from->format('Y-m-d'),
                    'updated_at' => $row->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
                ])
                ->values()
                ->all();

            $items[] = [
                ...SettingRegistry::toArrayForApi($key),
                'effective_value' => $resolved['value'],
                'source' => $resolved['source'],
                'effective_from' => $resolved['effective_from'],
                'effective_location_id' => $resolved['location_id'],
                'history' => $history,
            ];
        }

        return [
            'as_of' => $asOfDate,
            'location_id' => $locationId,
            'groups' => SettingRegistry::GROUPS,
            'settings' => $items,
        ];
    }

    /**
     * Upsert a dated setting row for (key, location_id, effective_from) and record an audit event.
     */
    public function save(
        string $key,
        mixed $rawValue,
        string $effectiveFrom,
        ?int $locationId,
        User $actor,
    ): Setting {
        $definition = SettingRegistry::getOrFail($key);

        if ($locationId !== null && ! $definition['allow_location_override']) {
            throw ApiException::unprocessable(
                "Setting '{$key}' cannot be overridden per location.",
                'SETTING_LOCATION_OVERRIDE_NOT_ALLOWED',
                ['location_id' => ["Setting '{$key}' applies company-wide only."]],
            );
        }

        if ($locationId !== null && ! Location::query()->whereKey($locationId)->exists()) {
            throw ApiException::unprocessable(
                'Selected location does not exist.',
                'VALIDATION_ERROR',
                ['location_id' => ['Selected location does not exist.']],
            );
        }

        $normalizedValue = SettingRegistry::normalizeValue($key, $rawValue);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($key, $normalizedValue, $effectiveFrom, $locationId, $actor, $audit): Setting {
            $query = Setting::query()
                ->where('key', $key)
                ->whereDate('effective_from', $effectiveFrom)
                ->lockForUpdate();

            if ($locationId === null) {
                $query->whereNull('location_id');
            } else {
                $query->where('location_id', $locationId);
            }

            $existing = $query->first();

            if ($existing !== null) {
                $oldValue = $existing->unwrapValue();
                $existing->forceFill([
                    'value' => ['v' => $normalizedValue],
                    'updated_by' => $actor->id,
                ])->save();

                $audit->record(
                    action: 'setting.saved',
                    entity: 'setting',
                    entityId: $existing->id,
                    old: [
                        'key' => $key,
                        'location_id' => $locationId,
                        'effective_from' => $effectiveFrom,
                        'value' => $oldValue,
                    ],
                    new: [
                        'key' => $key,
                        'location_id' => $locationId,
                        'effective_from' => $effectiveFrom,
                        'value' => $normalizedValue,
                    ],
                    actor: $actor,
                    locationId: $locationId,
                    diffOnly: false,
                );

                return $existing->refresh();
            }

            $created = Setting::query()->create([
                'key' => $key,
                'location_id' => $locationId,
                'value' => ['v' => $normalizedValue],
                'effective_from' => $effectiveFrom,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'setting.saved',
                entity: 'setting',
                entityId: $created->id,
                new: [
                    'key' => $key,
                    'location_id' => $locationId,
                    'effective_from' => $effectiveFrom,
                    'value' => $normalizedValue,
                ],
                actor: $actor,
                locationId: $locationId,
            );

            return $created;
        });
    }

    public function isModuleEnabled(string $moduleKey): bool
    {
        $key = str_starts_with($moduleKey, 'module.')
            ? $moduleKey
            : "module.{$moduleKey}.enabled";

        if (SettingRegistry::find($key) === null) {
            return false;
        }

        return $this->getValue($key) === true;
    }

    /**
     * Return module enable flags keyed by short module id (e.g. `sales => true`).
     *
     * @return array<string, bool>
     */
    public function moduleFlags(?string $asOf = null): array
    {
        $map = $this->effectiveMap($asOf, null);
        $flags = [];

        foreach (SettingRegistry::all() as $definition) {
            if ($definition['group'] !== 'modules') {
                continue;
            }

            $shortKey = substr($definition['key'], strlen('module.'), -strlen('.enabled'));
            $flags[$shortKey] = $map[$definition['key']]['value'] === true;
        }

        return $flags;
    }

    private function normalizeAsOfDate(DateTimeInterface|string|null $asOf): string
    {
        if ($asOf instanceof DateTimeInterface) {
            return $asOf->format('Y-m-d');
        }

        if (is_string($asOf) && trim($asOf) !== '') {
            return Carbon::parse($asOf)->format('Y-m-d');
        }

        return Carbon::now('Asia/Kolkata')->format('Y-m-d');
    }
}
