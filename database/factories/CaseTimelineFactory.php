<?php

namespace Database\Factories;

use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Services\CaseDeadlineService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CaseTimeline>
 */
class CaseTimelineFactory extends Factory
{
    public const EXTENSION_DAYS = CaseDeadlineService::EXTENSION_DAYS;

    public const SIXTIETH_DAY = CaseDeadlineService::SIXTIETH_DAY;

    public const HUNDRED_TWENTIETH_DAY = CaseDeadlineService::HUNDRED_TWENTIETH_DAY;

    public const FIR_TARGET_DAYS = CaseDeadlineService::FIR_TARGET_DAYS;

    /** @var list<string> */
    public const RECIPIENTS = [
        'Regional Director',
        'Commission en Banc',
        'Central Office - Legal Division',
        'Office of the Regional Prosecutor',
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $docketedOn = CarbonImmutable::parse(fake()->dateTimeBetween('-150 days', '-5 days'))->startOfDay();

        return array_merge(self::deadlinesFor($docketedOn), [
            'case_id' => fn () => CaseModel::factory(),
            'date_submission_rop' => null,
            'date_fir_submitted' => null,
            'date_submitted_to' => null,
        ]);
    }

    /**
     * @return array<string, CarbonImmutable>
     */
    public static function deadlinesFor(CarbonImmutable $docketedOn): array
    {
        return CaseDeadlineService::deadlinesFor($docketedOn);
    }

    public function docketedOn(CarbonImmutable|string $date): static
    {
        $docketedOn = CarbonImmutable::parse($date)->startOfDay();

        return $this->state(fn (array $attributes) => self::deadlinesFor($docketedOn));
    }

    public function ropSubmitted(int $daysAfterDocket): static
    {
        return $this->state(fn (array $attributes) => [
            'date_submission_rop' => CarbonImmutable::parse($attributes['date_of_docket'])
                ->addDays($daysAfterDocket),
        ]);
    }

    public function firSubmitted(int $daysAfterDocket, ?string $recipient = null): static
    {
        return $this->state(fn (array $attributes) => [
            'date_fir_submitted' => CarbonImmutable::parse($attributes['date_of_docket'])
                ->addDays($daysAfterDocket),
            'date_submitted_to' => $recipient ?? fake()->randomElement(self::RECIPIENTS),
        ]);
    }
}
