<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Services;

use App\Models\User;
use App\Modules\Core\Organization\Exceptions\OrganizationException;
use App\Modules\Core\Organization\Models\Company;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class CompanyService
{
    public function get(): Company
    {
        $company = Company::query()->orderBy('id')->first();

        if ($company === null) {
            throw new OrganizationException(
                'Company profile is not configured.',
                Response::HTTP_NOT_FOUND,
                'COMPANY_NOT_FOUND',
            );
        }

        return $company;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(array $data, int $version, User $actor): Company
    {
        return DB::transaction(function () use ($data, $version, $actor): Company {
            $company = Company::query()->orderBy('id')->lockForUpdate()->first();

            if ($company === null) {
                throw new OrganizationException(
                    'Company profile is not configured.',
                    Response::HTTP_NOT_FOUND,
                    'COMPANY_NOT_FOUND',
                );
            }

            if ($company->version !== $version) {
                throw new OrganizationException(
                    'This company profile was updated by someone else. Please reload and try again.',
                    Response::HTTP_CONFLICT,
                    'VERSION_CONFLICT',
                );
            }

            $attributes = [
                'legal_name' => $data['legal_name'],
                'trade_name' => $data['trade_name'] ?? null,
                'second_language_name' => $data['second_language_name'] ?? null,
                'gstin' => isset($data['gstin']) && $data['gstin'] !== '' ? strtoupper((string) $data['gstin']) : null,
                'state_code' => (string) $data['state_code'],
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'pincode' => $data['pincode'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'website' => $data['website'] ?? null,
                'fin_year_start_month' => (int) ($data['fin_year_start_month'] ?? $company->fin_year_start_month),
                'version' => $company->version + 1,
                'updated_by' => $actor->id,
            ];

            if (($data['clear_pan'] ?? false) === true) {
                $attributes['pan_encrypted'] = null;
            } elseif (isset($data['pan']) && is_string($data['pan']) && trim($data['pan']) !== '') {
                $attributes['pan_encrypted'] = strtoupper(trim($data['pan']));
            }

            $company->forceFill($attributes)->save();

            return $company->refresh();
        });
    }
}
