<?php

declare(strict_types=1);

namespace App\Modules\Masters\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Masters\Models\Party;
use App\Modules\Masters\Support\MastersQuerySupport;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class PartyService
{
    private const ALLOWED_SORTS = ['code', 'name', 'mobile', 'state_code', 'is_active', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, Party>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = Party::query();

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $pattern = MastersQuerySupport::escapeLike($search);
            $query->where(static function ($sub) use ($pattern): void {
                $sub->where('code', 'like', $pattern)
                    ->orWhere('name', 'like', $pattern)
                    ->orWhere('mobile', 'like', $pattern)
                    ->orWhere('gstin', 'like', $pattern);
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];
        if (array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if (isset($filters['type']) && is_string($filters['type']) && trim($filters['type']) !== '') {
            $type = strtolower(trim($filters['type']));
            if (in_array($type, Party::TYPES, true)) {
                $query->whereJsonContains('types', $type);
            }
        }

        if (isset($filters['state_code']) && is_string($filters['state_code']) && trim($filters['state_code']) !== '') {
            $query->where('state_code', trim($filters['state_code']));
        }

        [$col, $dir] = MastersQuerySupport::resolveSort($params, self::ALLOWED_SORTS, 'name');

        return $query->orderBy($col, $dir)->orderBy('id')->paginate(MastersQuerySupport::perPage($params));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Party
    {
        $name = trim((string) $data['name']);
        $codeInput = isset($data['code']) && is_string($data['code']) ? strtoupper(trim($data['code'])) : '';
        $types = $this->normalizeTypes($data['types']);
        $mobile = $this->nullableTrimmed($data['mobile'] ?? null);
        $email = $this->nullableTrimmed($data['email'] ?? null);
        $stateCode = $this->nullableTrimmed($data['state_code'] ?? null);
        $gstin = $this->nullableUpper($data['gstin'] ?? null);
        $address = $this->nullableTrimmed($data['address'] ?? null);
        $panRaw = $this->nullableUpper($data['pan'] ?? null);
        $creditMoney = array_key_exists('credit_limit_money', $data) && $data['credit_limit_money'] !== null && $data['credit_limit_money'] !== ''
            ? MastersQuerySupport::assertDecimalString($data['credit_limit_money'], 2, 'credit_limit_money', '0')
            : null;
        $creditFine = array_key_exists('credit_limit_fine', $data) && $data['credit_limit_fine'] !== null && $data['credit_limit_fine'] !== ''
            ? MastersQuerySupport::assertDecimalString($data['credit_limit_fine'], 3, 'credit_limit_fine', '0')
            : null;

        $audit = $this->auditService;

        return DB::transaction(function () use (
            $codeInput,
            $name,
            $mobile,
            $email,
            $types,
            $stateCode,
            $gstin,
            $panRaw,
            $address,
            $creditMoney,
            $creditFine,
            $actor,
            $audit,
        ): Party {
            $code = $codeInput !== '' ? $codeInput : $this->generateNextCode();

            $party = Party::query()->create([
                'code' => $code,
                'name' => $name,
                'mobile' => $mobile,
                'email' => $email,
                'types' => $types,
                'state_code' => $stateCode,
                'gstin' => $gstin,
                'pan_encrypted' => $panRaw,
                'pan_masked' => $panRaw !== null ? Party::maskPan($panRaw) : null,
                'address' => $address,
                'credit_limit_money' => $creditMoney,
                'credit_limit_fine' => $creditFine,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'master.party.created',
                entity: 'party',
                entityId: $party->id,
                new: $this->auditSnapshot($party),
                actor: $actor,
            );

            return $party;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Party $party, array $data, User $actor): Party
    {
        $expectedVersion = (int) $data['version'];
        $name = trim((string) $data['name']);
        $codeInput = isset($data['code']) && is_string($data['code']) ? strtoupper(trim($data['code'])) : '';
        $types = $this->normalizeTypes($data['types']);
        $mobile = $this->nullableTrimmed($data['mobile'] ?? null);
        $email = $this->nullableTrimmed($data['email'] ?? null);
        $stateCode = $this->nullableTrimmed($data['state_code'] ?? null);
        $gstin = $this->nullableUpper($data['gstin'] ?? null);
        $address = $this->nullableTrimmed($data['address'] ?? null);
        $panRaw = array_key_exists('pan', $data) && is_string($data['pan']) && trim($data['pan']) !== ''
            ? strtoupper(trim((string) $data['pan']))
            : null;
        $clearPan = filter_var($data['clear_pan'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $creditMoney = array_key_exists('credit_limit_money', $data) && $data['credit_limit_money'] !== null && $data['credit_limit_money'] !== ''
            ? MastersQuerySupport::assertDecimalString($data['credit_limit_money'], 2, 'credit_limit_money', '0')
            : null;
        $creditFine = array_key_exists('credit_limit_fine', $data) && $data['credit_limit_fine'] !== null && $data['credit_limit_fine'] !== ''
            ? MastersQuerySupport::assertDecimalString($data['credit_limit_fine'], 3, 'credit_limit_fine', '0')
            : null;

        $audit = $this->auditService;

        return DB::transaction(function () use (
            $party,
            $expectedVersion,
            $codeInput,
            $name,
            $mobile,
            $email,
            $types,
            $stateCode,
            $gstin,
            $panRaw,
            $clearPan,
            $address,
            $creditMoney,
            $creditFine,
            $actor,
            $audit,
        ): Party {
            $locked = Party::query()->whereKey($party->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Party');

            $old = $this->auditSnapshot($locked);

            $panEncrypted = $locked->pan_encrypted;
            $panMasked = $locked->pan_masked;
            if ($clearPan) {
                $panEncrypted = null;
                $panMasked = null;
            } elseif ($panRaw !== null) {
                $panEncrypted = $panRaw;
                $panMasked = Party::maskPan($panRaw);
            }

            $locked->forceFill([
                'code' => $codeInput !== '' ? $codeInput : $locked->code,
                'name' => $name,
                'mobile' => $mobile,
                'email' => $email,
                'types' => $types,
                'state_code' => $stateCode,
                'gstin' => $gstin,
                'pan_encrypted' => $panEncrypted,
                'pan_masked' => $panMasked,
                'address' => $address,
                'credit_limit_money' => $creditMoney,
                'credit_limit_fine' => $creditFine,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: 'master.party.updated',
                entity: 'party',
                entityId: $locked->id,
                old: $old,
                new: $this->auditSnapshot($locked),
                actor: $actor,
                diffOnly: false,
            );

            return $locked;
        });
    }

    public function setActive(Party $party, bool $active, int $expectedVersion, User $actor): Party
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($party, $active, $expectedVersion, $actor, $audit): Party {
            $locked = Party::query()->whereKey($party->id)->lockForUpdate()->firstOrFail();
            MastersQuerySupport::assertVersion($locked, $expectedVersion, 'Party');

            $oldActive = $locked->is_active;
            $locked->forceFill([
                'is_active' => $active,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: $active ? 'master.party.activated' : 'master.party.deactivated',
                entity: 'party',
                entityId: $locked->id,
                old: ['is_active' => $oldActive],
                new: ['is_active' => $active],
                actor: $actor,
            );

            return $locked;
        });
    }

    public function revealPan(Party $party, User $actor): string
    {
        $pan = $party->pan_encrypted;
        if ($pan === null || $pan === '') {
            throw ApiException::notFound('No PAN is stored for this party.', 'PAN_NOT_FOUND');
        }

        // DPDP Act audit log: record who viewed PAN without persisting plaintext PAN.
        $this->auditService->record(
            action: 'party.pan_viewed',
            entity: 'party',
            entityId: $party->id,
            new: [
                'party_code' => $party->code,
                'pan_masked' => $party->pan_masked,
            ],
            actor: $actor,
            diffOnly: false,
        );

        return $pan;
    }

    /**
     * @return list<string>
     */
    private function normalizeTypes(mixed $raw): array
    {
        if (! is_array($raw)) {
            throw ApiException::unprocessable('At least one party type is required.', 'VALIDATION_ERROR', [
                'types' => ['Select at least one of: customer, supplier, karigar.'],
            ]);
        }

        $normalized = [];
        foreach ($raw as $item) {
            if (! is_string($item)) {
                continue;
            }
            $value = strtolower(trim($item));
            if (in_array($value, Party::TYPES, true) && ! in_array($value, $normalized, true)) {
                $normalized[] = $value;
            }
        }

        if ($normalized === []) {
            throw ApiException::unprocessable('At least one valid party type is required.', 'VALIDATION_ERROR', [
                'types' => ['Select at least one of: customer, supplier, karigar.'],
            ]);
        }

        return $normalized;
    }

    private function generateNextCode(): string
    {
        $existing = Party::query()
            ->where('code', 'like', 'PTY-%')
            ->lockForUpdate()
            ->pluck('code');

        $maxNumber = 0;
        foreach ($existing as $code) {
            if (preg_match('/^PTY-(\d+)$/', $code, $matches) === 1) {
                $number = (int) $matches[1];
                if ($number > $maxNumber) {
                    $maxNumber = $number;
                }
            }
        }

        $next = $maxNumber + 1;
        do {
            $candidate = sprintf('PTY-%04d', $next);
            $next++;
        } while (Party::query()->where('code', $candidate)->exists());

        return $candidate;
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableUpper(mixed $value): ?string
    {
        $trimmed = $this->nullableTrimmed($value);

        return $trimmed === null ? null : strtoupper($trimmed);
    }

    /**
     * Audit snapshot excludes encrypted and plaintext PAN; only masked PAN is recorded.
     *
     * @return array<string, mixed>
     */
    private function auditSnapshot(Party $party): array
    {
        return [
            'code' => $party->code,
            'name' => $party->name,
            'mobile' => $party->mobile,
            'email' => $party->email,
            'types' => $party->types,
            'state_code' => $party->state_code,
            'gstin' => $party->gstin,
            'pan_masked' => $party->pan_masked,
            'has_pan' => $party->pan_encrypted !== null && $party->pan_encrypted !== '',
            'address' => $party->address,
            'credit_limit_money' => $party->credit_limit_money,
            'credit_limit_fine' => $party->credit_limit_fine,
            'is_active' => $party->is_active,
        ];
    }
}
