<?php

namespace Database\Factories;

use App\Models\CaseModel;
use App\Models\Victim;
use Database\Factories\Support\PhilippineNames;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Victim>
 */
class VictimFactory extends Factory
{
    /** @var list<string> */
    public const STATUSES = [
        'Injured', 'Detained', 'Deceased', 'Missing',
        'Harassed', 'Displaced', 'Threatened', 'Released',
    ];

    /** @var list<string> */
    public const SECTORS = [
        'Farmer', 'Fisherfolk', 'Urban poor', 'Indigenous peoples',
        'Student', 'Labor', 'Women', 'Children', 'Elderly',
        'Persons with disability', 'Church worker', 'Media',
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'case_id' => fn () => CaseModel::factory(),
            'name' => PhilippineNames::person(),
            'age' => fake()->optional(0.85)->numberBetween(3, 88),
            'status' => fake()->randomElement(self::STATUSES),
            'sector' => fake()->randomElement(self::SECTORS),
        ];
    }

    public function ageUnknown(): static
    {
        return $this->state(fn (array $attributes) => ['age' => null]);
    }
}
