<?php

declare(strict_types=1);

namespace App\Modules\Masters\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Masters\Models\ChargeChart;
use App\Modules\Masters\Support\ChargeChartRuleValidator;
use App\Modules\Masters\Support\MastersQuerySupport;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class ChargeChartService
{
    private const ALLOWED_SORTS = ['name', 'is_active', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, ChargeChart>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = ChargeChart::query();

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $query->where('name', 'like', MastersQuerySupport::escapeLike($search));
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        [$col, $dir] = MastersQuerySupport::resolveSort($params, self::ALLOWED_SORTS, 'name');

        return $query->orderBy($col, $dir)->orderBy('id')->paginate(MastersQuerySupport::perPage($params));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): ChargeChart
    {
        $name = trim((string) $data['name']);
        $partyId = isset($data['party_id']) ? (int) $data['party_id'] : null;
        /** @var array<string, mixed> $rawRules */
        $rawRules = $data['rules'];
        $rules = ChargeChartRuleValidator::validate($rawRules);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($name, $partyId, $rules, $actor, $audit): ChargeChart {
            $chart = ChargeChart::query()->create([
                'name' => $name,
                'party_id' => $partyId,
                'rules' => $rules,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'master.charge_chart.created',
                entity: 'charge_chart',
                entityId: $chart->id,
                new: ['name' => $name, 'party_id' => $partyId, 'rules' => $rules],
                actor: $actor,
            );

            return $chart;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ChargeChart $chart, array $data, User $actor): ChargeChart
    {
        $expectedVersion = (int) $data['version'];
        $name = trim((string) $data['name']);
        $partyId = isset($data['party_id']) ? (int) $data['party_id'] : null;
        /** @var array<string, mixed> $rawRules */
        $rawRules = $data['rules'];
        $rules = ChargeChartRuleValidator::validate($rawRules);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($chart, $expectedVersion, $name, $partyId, $rules, $actor, $audit): ChargeChart {
            $locked = ChargeChart::query()->whereKey($chart->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Charge chart');

            $old = ['name' => $locked->name, 'party_id' => $locked->party_id, 'rules' => $locked->rules];
            $locked->forceFill([
                'name' => $name,
                'party_id' => $partyId,
                'rules' => $rules,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: 'master.charge_chart.updated',
                entity: 'charge_chart',
                entityId: $locked->id,
                old: $old,
                new: ['name' => $locked->name, 'party_id' => $locked->party_id, 'rules' => $locked->rules],
                actor: $actor,
                diffOnly: false,
            );

            return $locked;
        });
    }

    public function setActive(ChargeChart $chart, bool $active, int $expectedVersion, User $actor): ChargeChart
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($chart, $active, $expectedVersion, $actor, $audit): ChargeChart {
            $locked = ChargeChart::query()->whereKey($chart->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Charge chart');

            $oldActive = $locked->is_active;
            $locked->forceFill([
                'is_active' => $active,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: $active ? 'master.charge_chart.activated' : 'master.charge_chart.deactivated',
                entity: 'charge_chart',
                entityId: $locked->id,
                old: ['is_active' => $oldActive],
                new: ['is_active' => $active],
                actor: $actor,
            );

            return $locked;
        });
    }
}
