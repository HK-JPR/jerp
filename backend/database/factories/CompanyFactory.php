<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Core\Organization\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
final class CompanyFactory extends Factory
{
    protected $model = Company::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $pan = 'AAACA'.fake()->numerify('####').'A';

        return [
            'legal_name' => fake()->company(),
            'trade_name' => fake()->company(),
            'address' => fake()->streetAddress(),
            'city' => 'Mumbai',
            'state_code' => '27',
            'pincode' => '400001',
            'gstin' => '27'.$pan.'1Z5',
            'pan' => $pan,
            'phone' => '+9198200'.fake()->numerify('#####'),
            'email' => fake()->companyEmail(),
            'website' => 'https://example.in',
            'financial_year_start_month' => 4,
            'timezone' => 'Asia/Kolkata',
            'currency_code' => 'INR',
            'version' => 1,
        ];
    }
}
