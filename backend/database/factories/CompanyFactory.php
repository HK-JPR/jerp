<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Core\Organization\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'legal_name' => 'Alankar Jewellers Pvt. Ltd.',
            'trade_name' => 'Alankar Jewels',
            'second_language_name' => null,
            'gstin' => '27AABCA1234F1Z5',
            'pan_encrypted' => 'AABCA1234F',
            'state_code' => '27',
            'address' => '14 Zaveri Bazaar, Kalbadevi',
            'city' => 'Mumbai',
            'pincode' => '400002',
            'phone' => '+912222401122',
            'email' => 'accounts@alankarjewels.in',
            'website' => 'https://alankarjewels.in',
            'fin_year_start_month' => 4,
            'version' => 1,
        ];
    }
}
