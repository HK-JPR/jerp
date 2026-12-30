<?php

declare(strict_types=1);

namespace App\Modules\Masters\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Masters\Models\TaxCode;
use App\Modules\Masters\Support\MastersQuerySupport;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class TaxCodeService
{
    private const ALLOWED_SORTS = ['code', 'name', 'rate', 'effective_from', 'is_active', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * Resolve the active effective-dated tax code for a given code and date.
     */
    public function resolveEffective(string $code, DateTimeInterface|string|null $asOf = null): ?TaxCode
    {
        $normalizedCode = strtoupper(trim($code));
        $asOfDate = $asOf instanceof DateTimeInterface
            ? $asOf->format('Y-m-d')
            : (is_string($asOf) && trim($asOf) !== '' ? Carbon::parse($asOf)->format('Y-m-d') : Carbon::now('Asia/Kolkata')->format('Y-m-d'));

        return TaxCode::query()
            ->where('code', $normalizedCode)
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $asOfDate)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, TaxCode>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = TaxCode::query();

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $like = MastersQuerySupport::escapeLike($search);
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('code', 'like', $like)->orWhere('name', 'like', $like);
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];
        if (isset($filters['code']) && is_string($filters['code']) && trim($filters['code']) !== '') {
            $query->where('code', strtoupper(trim($filters['code'])));
        }
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        [$col, $dir] = MastersQuerySupport::resolveSort($params, self::ALLOWED_SORTS, 'code');

        return $query->orderBy($col, $dir)->orderByDesc('effective_from')->paginate(MastersQuerySupport::perPage($params));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): TaxCode
    {
        $code = strtoupper(trim((string) $data['code']));
        $name = trim((string) $data['name']);
        $rate = MastersQuerySupport::assertDecimalString($data['rate'], 3, 'rate', '0.000', '100.000');
        $effectiveFrom = trim((string) $data['effective_from']);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($code, $name, $rate, $effectiveFrom, $actor, $audit): TaxCode {
            $taxCode = TaxCode::query()->create([
                'code' => $code,
                'name' => $name,
                'rate' => $rate,
                'effective_from' => $effectiveFrom,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'master.tax_code.created',
                entity: 'tax_code',
                entityId: $taxCode->id,
                new: ['code' => $code, 'name' => $name, 'rate' => $rate, 'effective_from' => $effectiveFrom],
                actor: $actor,
            );

            return $taxCode;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(TaxCode $taxCode, array $data, User $actor): TaxCode
    {
        $expectedVersion = (int) $data['version'];
        $code = strtoupper(trim((string) $data['code']));
        $name = trim((string) $data['name']);
        $rate = MastersQuerySupport::assertDecimalString($data['rate'], 3, 'rate', '0.000', '100.000');
        $effectiveFrom = trim((string) $data['effective_from']);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($taxCode, $expectedVersion, $code, $name, $rate, $effectiveFrom, $actor, $audit): TaxCode {
            $locked = TaxCode::query()->whereKey($taxCode->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Tax code');

            $old = [
                'code' => $locked->code,
                'name' => $locked->name,
                'rate' => $locked->rate,
                'effective_from' => $locked->effective_from->format('Y-m-d'),
            ];
            $locked->forceFill([
                'code' => $code,
                'name' => $name,
                'rate' => $rate,
                'effective_from' => $effectiveFrom,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: 'master.tax_code.updated',
                entity: 'tax_code',
                entityId: $locked->id,
                old: $old,
                new: [
                    'code' => $locked->code,
                    'name' => $locked->name,
                    'rate' => $locked->rate,
                    'effective_from' => $locked->effective_from->format('Y-m-d'),
                ],
                actor: $actor,
            );

            return $locked;
        });
    }

    public function setActive(TaxCode $taxCode, bool $active, int $expectedVersion, User $actor): TaxCode
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($taxCode, $active, $expectedVersion, $actor, $audit): TaxCode {
            $locked = TaxCode::query()->whereKey($taxCode->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Tax code');

            $oldActive = $locked->is_active;
            $locked->forceFill([
                'is_active' => $active,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: $active ? 'master.tax_code.activated' : 'master.tax_code.deactivated',
                entity: 'tax_code',
                entityId: $locked->id,
                old: ['is_active' => $oldActive],
                new: ['is_active' => $active],
                actor: $actor,
            );

            return $locked;
        });
    }
}
