<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Core\Organization\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Location>
 */
final class LocationFactory extends Factory
{
    protected $model = Location::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('LOC###')),
            'name' => fake()->city().' Showroom',
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'state_code' => '27',
            'pincode' => '400001',
            'gstin' => '27AAACA1234A1Z5',
            'phone' => '+9198201'.fake()->numerify('#####'),
            'email' => fake()->companyEmail(),
            'is_active' => true,
            'version' => 1,
        ];
    }
}
