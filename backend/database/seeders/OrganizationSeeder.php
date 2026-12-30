<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use Illuminate\Database\Seeder;

class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        if (! Company::query()->exists()) {
            Company::query()->create([
                'legal_name' => 'Alankar Jewels Pvt. Ltd.',
                'trade_name' => 'Alankar Jewels',
                'address' => '142 Zaveri Bazaar, Kalbadevi',
                'city' => 'Mumbai',
                'state_code' => '27',
                'pincode' => '400002',
                'gstin' => '27AAACA1234A1Z5',
                'pan' => 'AAACA1234A',
                'phone' => '+912240012345',
                'email' => 'accounts@alankarjewels.in',
                'website' => 'https://alankarjewels.in',
                'financial_year_start_month' => 4,
                'timezone' => 'Asia/Kolkata',
                'currency_code' => 'INR',
                'version' => 1,
            ]);
        }

        $locations = [
            [
                'code' => 'MAIN',
                'name' => 'Main Showroom',
                'address' => '142 Zaveri Bazaar, Kalbadevi',
                'city' => 'Mumbai',
                'state_code' => '27',
                'pincode' => '400002',
                'gstin' => '27AAACA1234A1Z5',
                'phone' => '+912240012345',
                'email' => 'showroom@alankarjewels.in',
                'is_active' => true,
            ],
            [
                'code' => 'WS01',
                'name' => 'Workshop',
                'address' => '18 Opera House Industrial Estate',
                'city' => 'Mumbai',
                'state_code' => '27',
                'pincode' => '400004',
                'gstin' => '27AAACA1234A1Z5',
                'phone' => '+912240012346',
                'email' => 'workshop@alankarjewels.in',
                'is_active' => true,
            ],
            [
                'code' => 'WH01',
                'name' => 'Wholesale Vault',
                'address' => '220 Johari Bazaar',
                'city' => 'Jaipur',
                'state_code' => '08',
                'pincode' => '302003',
                'gstin' => '08AAACA1234A1Z8',
                'phone' => '+911414002345',
                'email' => 'wholesale@alankarjewels.in',
                'is_active' => true,
            ],
        ];

        foreach ($locations as $location) {
            Location::query()->firstOrCreate(
                ['code' => $location['code']],
                [...$location, 'version' => 1],
            );
        }

        $hasGeneral = Department::query()->where('is_general', true)->exists();

        $departments = [
            ['code' => 'GEN', 'name' => 'General', 'is_general' => ! $hasGeneral, 'is_active' => true],
            ['code' => 'RET', 'name' => 'Retail', 'is_general' => false, 'is_active' => true],
            ['code' => 'MFG', 'name' => 'Manufacturing', 'is_general' => false, 'is_active' => true],
            ['code' => 'WHL', 'name' => 'Wholesale', 'is_general' => false, 'is_active' => true],
        ];

        foreach ($departments as $department) {
            Department::query()->firstOrCreate(
                ['code' => $department['code']],
                [...$department, 'version' => 1],
            );
        }
    }
}
