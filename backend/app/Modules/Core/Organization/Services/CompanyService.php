<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Organization\Models\Company;
use App\Support\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;

final class CompanyService
{
    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    public function current(): ?Company
    {
        return Company::query()->orderBy('id')->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsert(array $data, User $actor): Company
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($data, $actor, $audit): Company {
            $company = Company::query()->orderBy('id')->lockForUpdate()->first();

            $payload = self::normalizePayload($data);

            if ($company === null) {
                $created = Company::query()->create([
                    ...$payload,
                    'timezone' => 'Asia/Kolkata',
                    'currency_code' => 'INR',
                    'version' => 1,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                $audit->record(
                    action: 'company.created',
                    entity: 'company',
                    entityId: $created->id,
                    new: $payload,
                    actor: $actor,
                );

                return $created;
            }

            $expectedVersion = isset($data['version']) ? (int) $data['version'] : null;
            if ($expectedVersion === null || $expectedVersion !== $company->version) {
                throw ApiException::conflict(
                    'Company profile was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            $before = $company->only(array_keys($payload));

            $company->fill([
                ...$payload,
                'version' => $company->version + 1,
                'updated_by' => $actor->id,
            ]);
            $company->save();

            $audit->record(
                action: 'company.updated',
                entity: 'company',
                entityId: $company->id,
                old: $before,
                new: $company->only(array_keys($payload)),
                actor: $actor,
            );

            return $company->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function normalizePayload(array $data): array
    {
        $upper = static function (mixed $value): ?string {
            if (! is_string($value)) {
                return null;
            }
            $trimmed = strtoupper(trim($value));

            return $trimmed === '' ? null : $trimmed;
        };

        $nullableTrim = static function (mixed $value): ?string {
            if (! is_string($value)) {
                return null;
            }
            $trimmed = trim($value);

            return $trimmed === '' ? null : $trimmed;
        };

        return [
            'legal_name' => trim((string) $data['legal_name']),
            'trade_name' => $nullableTrim($data['trade_name'] ?? null),
            'address' => $nullableTrim($data['address'] ?? null),
            'city' => $nullableTrim($data['city'] ?? null),
            'state_code' => $nullableTrim($data['state_code'] ?? null),
            'pincode' => $nullableTrim($data['pincode'] ?? null),
            'gstin' => $upper($data['gstin'] ?? null),
            'pan' => $upper($data['pan'] ?? null),
            'phone' => $nullableTrim($data['phone'] ?? null),
            'email' => $nullableTrim($data['email'] ?? null),
            'website' => $nullableTrim($data['website'] ?? null),
            'financial_year_start_month' => isset($data['financial_year_start_month'])
                ? (int) $data['financial_year_start_month']
                : 4,
        ];
    }
}
