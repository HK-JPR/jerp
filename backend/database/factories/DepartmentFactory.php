<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Core\Organization\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = strtoupper($this->faker->unique()->bothify('??##'));

        return [
            'code' => 'DPT-'.$suffix,
            'name' => 'Dept '.$suffix,
            'is_general' => false,
            'is_active' => true,
            'version' => 1,
        ];
    }

    public function general(): static
    {
        return $this->state(fn (): array => [
            'code' => 'GEN',
            'name' => 'General',
            'is_general' => true,
            'is_active' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
