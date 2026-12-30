<?php

declare(strict_types=1);

namespace App\Modules\Masters\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Masters\Models\MetalRate;
use App\Modules\Masters\Models\Purity;
use App\Modules\Masters\Support\MastersQuerySupport;
use App\Support\Exceptions\ApiException;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class MetalRateService
{
    public const TIMEZONE = 'Asia/Kolkata';

    private const ALLOWED_SORTS = ['effective_at', 'sale_rate', 'buy_rate', 'created_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, MetalRate>
     */
    public function listHistory(array $params): LengthAwarePaginator
    {
        $query = MetalRate::query()->with(['metal:id,code,name', 'purity:id,metal_id,name,percent', 'location:id,code,name', 'user:id,name']);

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];

        if (isset($filters['metal_id']) && $filters['metal_id'] !== '') {
            $query->where('metal_id', (int) $filters['metal_id']);
        }

        if (isset($filters['purity_id']) && $filters['purity_id'] !== '') {
            $query->where('purity_id', (int) $filters['purity_id']);
        }

        if (isset($filters['location_id']) && $filters['location_id'] !== '') {
            $locFilter = (string) $filters['location_id'];
            if ($locFilter === 'company' || $locFilter === 'null') {
                $query->whereNull('location_id');
            } else {
                $query->where('location_id', (int) $locFilter);
            }
        }

        if (isset($filters['date_from']) && is_string($filters['date_from']) && trim($filters['date_from']) !== '') {
            $from = Carbon::createFromFormat('Y-m-d', trim($filters['date_from']), self::TIMEZONE);
            if ($from instanceof Carbon) {
                $query->where('effective_at', '>=', $from->startOfDay()->utc());
            }
        }

        if (isset($filters['date_to']) && is_string($filters['date_to']) && trim($filters['date_to']) !== '') {
            $to = Carbon::createFromFormat('Y-m-d', trim($filters['date_to']), self::TIMEZONE);
            if ($to instanceof Carbon) {
                $query->where('effective_at', '<=', $to->endOfDay()->utc());
            }
        }

        [$col, $dir] = MastersQuerySupport::resolveSort($params, self::ALLOWED_SORTS, '-effective_at');

        return $query->orderBy($col, $dir)->orderByDesc('id')->paginate(MastersQuerySupport::perPage($params));
    }

    /**
     * Resolve the daily rate board for every active purity as of the given date (defaults to today IST).
     * Prefers a location-specific override when `$locationId` is given and falls back to company-wide (`NULL`).
     *
     * @return array{
     *   date: string,
     *   timezone: string,
     *   location_id: int|null,
     *   has_any_today_rate: bool,
     *   has_all_today_rates: bool,
     *   rates: list<array<string, mixed>>
     * }
     */
    public function todayBoard(?int $locationId = null, ?string $asOfDate = null): array
    {
        $nowIst = Carbon::now(self::TIMEZONE);
        $targetIst = $nowIst;
        if ($asOfDate !== null && trim($asOfDate) !== '') {
            $parsed = Carbon::createFromFormat('Y-m-d', trim($asOfDate), self::TIMEZONE);
            if ($parsed instanceof Carbon) {
                $targetIst = $parsed;
            }
        }

        $dateString = $targetIst->format('Y-m-d');
        $endOfDayUtc = $targetIst->copy()->endOfDay()->utc();
        $startOfDayIst = $targetIst->copy()->startOfDay();
        $endOfDayIst = $targetIst->copy()->endOfDay();

        $purities = Purity::query()
            ->with('metal:id,code,name,is_active')
            ->where('is_active', true)
            ->whereHas('metal', static function ($q): void {
                $q->where('is_active', true);
            })
            ->orderBy('metal_id')
            ->orderByDesc('percent')
            ->orderBy('id')
            ->get();

        $rows = [];
        $hasAnyToday = false;
        $hasAllToday = $purities->isNotEmpty();

        foreach ($purities as $purity) {
            $rate = $this->resolveEffective($purity->id, $locationId, $endOfDayUtc);

            $source = 'missing';
            $isToday = false;
            if ($rate instanceof MetalRate) {
                $source = $rate->location_id !== null ? 'location' : 'company';
                $effectiveIst = $rate->effective_at->copy()->timezone(self::TIMEZONE);
                $isToday = $effectiveIst->betweenIncluded($startOfDayIst, $endOfDayIst);
            }

            if ($isToday) {
                $hasAnyToday = true;
            } else {
                $hasAllToday = false;
            }

            $rows[] = [
                'metal_id' => $purity->metal_id,
                'metal_code' => $purity->metal->code,
                'metal_name' => $purity->metal->name,
                'purity_id' => $purity->id,
                'purity_name' => $purity->name,
                'purity_percent' => $purity->percent,
                'rate_id' => $rate?->id,
                'location_id' => $rate?->location_id,
                'location_name' => $rate?->location?->name,
                'sale_rate' => $rate?->sale_rate,
                'buy_rate' => $rate?->buy_rate,
                'effective_at' => $rate?->effective_at->toIso8601String(),
                'source' => $source,
                'is_today' => $isToday,
            ];
        }

        return [
            'date' => $dateString,
            'timezone' => self::TIMEZONE,
            'location_id' => $locationId,
            'has_any_today_rate' => $hasAnyToday,
            'has_all_today_rates' => $hasAllToday,
            'rates' => $rows,
        ];
    }

    /**
     * Resolve the latest effective rate for a purity, preferring location override over company-wide default.
     * Reused by P1.12 calculation engine and billing's missing-rate guard.
     */
    public function resolveEffective(int $purityId, ?int $locationId = null, DateTimeInterface|string|null $asOf = null): ?MetalRate
    {
        $asOfUtc = match (true) {
            $asOf instanceof DateTimeInterface => Carbon::instance($asOf)->utc(),
            is_string($asOf) && trim($asOf) !== '' => Carbon::parse($asOf, self::TIMEZONE)->utc(),
            default => Carbon::now('UTC'),
        };

        if ($locationId !== null) {
            $locationRate = MetalRate::query()
                ->with(['metal:id,code,name', 'purity:id,metal_id,name,percent', 'location:id,code,name'])
                ->where('purity_id', $purityId)
                ->where('location_id', $locationId)
                ->where('effective_at', '<=', $asOfUtc)
                ->orderByDesc('effective_at')
                ->orderByDesc('id')
                ->first();

            if ($locationRate instanceof MetalRate) {
                return $locationRate;
            }
        }

        return MetalRate::query()
            ->with(['metal:id,code,name', 'purity:id,metal_id,name,percent', 'location:id,code,name'])
            ->where('purity_id', $purityId)
            ->whereNull('location_id')
            ->where('effective_at', '<=', $asOfUtc)
            ->orderByDesc('effective_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): MetalRate
    {
        $metalId = (int) $data['metal_id'];
        $purityId = (int) $data['purity_id'];
        $locationId = isset($data['location_id']) ? (int) $data['location_id'] : null;

        $saleRate = MastersQuerySupport::assertDecimalString($data['sale_rate'] ?? null, 2, 'sale_rate', '0.01');
        $buyRate = MastersQuerySupport::assertDecimalString($data['buy_rate'] ?? null, 2, 'buy_rate', '0.01');

        $purity = Purity::query()->find($purityId);
        if (! $purity instanceof Purity) {
            throw ApiException::unprocessable('Selected purity does not exist.', 'VALIDATION_ERROR', [
                'purity_id' => ['Selected purity does not exist.'],
            ]);
        }

        if ($purity->metal_id !== $metalId) {
            throw ApiException::unprocessable('Selected purity does not belong to the selected metal.', 'VALIDATION_ERROR', [
                'purity_id' => ['Selected purity must belong to the selected metal.'],
            ]);
        }

        if ($locationId !== null && ! Location::query()->whereKey($locationId)->exists()) {
            throw ApiException::unprocessable('Selected location does not exist.', 'VALIDATION_ERROR', [
                'location_id' => ['Selected location does not exist.'],
            ]);
        }

        $effectiveAt = isset($data['effective_at']) && is_string($data['effective_at']) && trim($data['effective_at']) !== ''
            ? Carbon::parse(trim($data['effective_at']), self::TIMEZONE)->utc()
            : Carbon::now('UTC');

        $audit = $this->auditService;

        return DB::transaction(static function () use ($metalId, $purityId, $locationId, $saleRate, $buyRate, $effectiveAt, $actor, $audit): MetalRate {
            $rate = MetalRate::query()->create([
                'metal_id' => $metalId,
                'purity_id' => $purityId,
                'location_id' => $locationId,
                'sale_rate' => $saleRate,
                'buy_rate' => $buyRate,
                'effective_at' => $effectiveAt,
                'user_id' => $actor->id,
                'created_at' => Carbon::now('UTC'),
            ]);

            $audit->record(
                action: 'master.metal_rate.created',
                entity: 'metal_rate',
                entityId: $rate->id,
                new: [
                    'metal_id' => $rate->metal_id,
                    'purity_id' => $rate->purity_id,
                    'location_id' => $rate->location_id,
                    'sale_rate' => $rate->sale_rate,
                    'buy_rate' => $rate->buy_rate,
                    'effective_at' => $rate->effective_at->toIso8601String(),
                ],
                actor: $actor,
                locationId: $rate->location_id,
                diffOnly: false,
            );

            return $rate->load(['metal:id,code,name', 'purity:id,metal_id,name,percent', 'location:id,code,name', 'user:id,name']);
        });
    }
}
