<?php

namespace Database\Factories;

use App\Models\CaseModel;
use App\Models\Respondent;
use Database\Factories\Support\PhilippineNames;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Respondent>
 */
class RespondentFactory extends Factory
{
    /** @var list<string> */
    public const CIVILIAN_SECTORS = [
        'Barangay official', 'LGU', 'Private individual', 'Private security',
    ];

    /** @var list<string> */
    public const UNIFORMED_STATUSES = [
        'Active duty', 'Suspended', 'Reassigned', 'Relieved', 'On leave', 'Retired',
    ];

    /** @var list<string> */
    public const CIVILIAN_STATUSES = [
        'Under investigation', 'Summoned', 'Responded to notice', 'No response',
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return array_merge(
            fake()->boolean(70) ? $this->uniformed() : $this->civilian(),
            [
                'case_id' => fn () => CaseModel::factory(),
                'age' => fake()->optional(0.6)->numberBetween(21, 64),
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function uniformed(): array
    {
        $agency = fake()->randomElement(PhilippineNames::uniformedAgencies());

        return [
            'name' => PhilippineNames::officerOf($agency),
            'status' => fake()->optional(0.75)->randomElement(self::UNIFORMED_STATUSES),
            'sector' => fake()->boolean(85) ? $agency : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function civilian(): array
    {
        return [
            'name' => PhilippineNames::civilianRespondent(),
            'status' => fake()->optional(0.75)->randomElement(self::CIVILIAN_STATUSES),
            'sector' => fake()->optional(0.85)->randomElement(self::CIVILIAN_SECTORS),
        ];
    }

    public function unidentified(): static
    {
        return $this->state(fn (array $attributes) => [
            'age' => null,
            'status' => null,
            'sector' => null,
        ]);
    }
}
