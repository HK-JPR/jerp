<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Core\Organization\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    protected $model = Location::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = strtoupper($this->faker->unique()->bothify('##??'));

        return [
            'code' => 'LOC-'.$suffix,
            'name' => $this->faker->city().' Showroom',
            'address' => $this->faker->streetAddress(),
            'city' => $this->faker->city(),
            'pincode' => '400002',
            'state_code' => '27',
            'gstin' => null,
            'phone' => '+912222401199',
            'email' => $this->faker->safeEmail(),
            'is_active' => true,
            'version' => 1,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
