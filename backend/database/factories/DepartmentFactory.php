<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Core\Organization\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Department>
 */
final class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('DEP###')),
            'name' => fake()->unique()->words(2, true),
            'is_general' => false,
            'is_active' => true,
            'version' => 1,
        ];
    }

    public function general(): self
    {
        return $this->state(fn (): array => [
            'code' => 'GEN',
            'name' => 'General',
            'is_general' => true,
            'is_active' => true,
        ]);
    }
}
