<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Tenant::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name'              => $this->faker->company(),
            'nit'               => $this->faker->numerify('########-#'),
            'nrc'               => $this->faker->numerify('#######-#'),
            'economic_activity' => '4520', // Auto repair default
            'municipality_code' => '0101', // San Salvador
            'is_active'         => true,
        ];
    }
}
