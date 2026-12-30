<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'aarav@alankarjewels.in'],
            [
                'name' => 'Aarav Shah',
                'mobile' => '+919820144510',
                'email_verified_at' => now(),
                'password' => Hash::make('Alankar@2026!'),
                'is_active' => true,
                'password_changed_at' => now(),
            ],
        );

        $this->call(AccessSeeder::class);
        $this->call(OrganizationSeeder::class);
        $this->call(UserScopeSeeder::class);
        $this->call(NumberSeriesSeeder::class);
        $this->call(WorkflowDefinitionSeeder::class);
        $this->call(MastersSeeder::class);
        $this->call(PartiesAndRatesSeeder::class);
    }
}
