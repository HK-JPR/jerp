<?php

declare(strict_types=1);

namespace App\Modules\Masters\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Masters\Models\PaymentMode;
use App\Modules\Masters\Support\MastersQuerySupport;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class PaymentModeService
{
    private const ALLOWED_SORTS = ['code', 'name', 'is_cash', 'requires_reference', 'is_active', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, PaymentMode>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = PaymentMode::query();

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $like = MastersQuerySupport::escapeLike($search);
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('code', 'like', $like)->orWhere('name', 'like', $like);
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];
        if (array_key_exists('is_cash', $filters) && $filters['is_cash'] !== null && $filters['is_cash'] !== '') {
            $query->where('is_cash', filter_var($filters['is_cash'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        [$col, $dir] = MastersQuerySupport::resolveSort($params, self::ALLOWED_SORTS, 'name');

        return $query->orderBy($col, $dir)->orderBy('id')->paginate(MastersQuerySupport::perPage($params));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): PaymentMode
    {
        $code = strtoupper(trim((string) $data['code']));
        $name = trim((string) $data['name']);
        $accountId = isset($data['ledger_account_id'])
            ? (int) $data['ledger_account_id']
            : null;
        $isCash = (bool) ($data['is_cash'] ?? false);
        $requiresReference = (bool) ($data['requires_reference'] ?? false);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($code, $name, $accountId, $isCash, $requiresReference, $actor, $audit): PaymentMode {
            $mode = PaymentMode::query()->create([
                'code' => $code,
                'name' => $name,
                'ledger_account_id' => $accountId,
                'is_cash' => $isCash,
                'requires_reference' => $requiresReference,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'master.payment_mode.created',
                entity: 'payment_mode',
                entityId: $mode->id,
                new: ['code' => $code, 'name' => $name, 'is_cash' => $isCash, 'requires_reference' => $requiresReference],
                actor: $actor,
            );

            return $mode;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PaymentMode $mode, array $data, User $actor): PaymentMode
    {
        $expectedVersion = (int) $data['version'];
        $code = strtoupper(trim((string) $data['code']));
        $name = trim((string) $data['name']);
        $accountId = isset($data['ledger_account_id'])
            ? (int) $data['ledger_account_id']
            : null;
        $isCash = (bool) ($data['is_cash'] ?? false);
        $requiresReference = (bool) ($data['requires_reference'] ?? false);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($mode, $expectedVersion, $code, $name, $accountId, $isCash, $requiresReference, $actor, $audit): PaymentMode {
            $locked = PaymentMode::query()->whereKey($mode->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Payment mode');

            $old = [
                'code' => $locked->code,
                'name' => $locked->name,
                'ledger_account_id' => $locked->ledger_account_id,
                'is_cash' => $locked->is_cash,
                'requires_reference' => $locked->requires_reference,
            ];

            $locked->forceFill([
                'code' => $code,
                'name' => $name,
                'ledger_account_id' => $accountId,
                'is_cash' => $isCash,
                'requires_reference' => $requiresReference,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: 'master.payment_mode.updated',
                entity: 'payment_mode',
                entityId: $locked->id,
                old: $old,
                new: [
                    'code' => $locked->code,
                    'name' => $locked->name,
                    'ledger_account_id' => $locked->ledger_account_id,
                    'is_cash' => $locked->is_cash,
                    'requires_reference' => $locked->requires_reference,
                ],
                actor: $actor,
            );

            return $locked;
        });
    }

    public function setActive(PaymentMode $mode, bool $active, int $expectedVersion, User $actor): PaymentMode
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($mode, $active, $expectedVersion, $actor, $audit): PaymentMode {
            $locked = PaymentMode::query()->whereKey($mode->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Payment mode');

            $oldActive = $locked->is_active;
            $locked->forceFill([
                'is_active' => $active,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: $active ? 'master.payment_mode.activated' : 'master.payment_mode.deactivated',
                entity: 'payment_mode',
                entityId: $locked->id,
                old: ['is_active' => $oldActive],
                new: ['is_active' => $active],
                actor: $actor,
            );

            return $locked;
        });
    }
}
