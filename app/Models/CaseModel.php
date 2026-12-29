<?php

namespace App\Models;

use App\Services\CaseDeadlineService;
use App\Support\MultiValueFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class CaseModel extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const STATUS_DOCKETED = 'Docketed';

    public const STATUS_CLOSED = 'Closed';

    public const STATUS_UNDER_INVESTIGATION = 'Under investigation';

    public const STATUS_FOR_REVIEW = 'For review';

    /** @var array<string, string> */
    public const STATUS_COLOURS = [
        self::STATUS_DOCKETED => '#1d4ed8',
        self::STATUS_UNDER_INVESTIGATION => '#0f766e',
        self::STATUS_FOR_REVIEW => '#6d28d9',
        self::STATUS_CLOSED => '#475569',
    ];

    protected $table = 'cases';

    protected $fillable = [
        'docket_no',
        'case_title',
        'incident_details',
        'source_info',
        'investigator_id',
        'status',
        'complexity_weight',
        'is_torture_case',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'investigator_id' => 'integer',
            'complexity_weight' => 'integer',
            'complexity_defaulted_on_import' => 'boolean',
            'lock_version' => 'integer',
            'is_torture_case' => 'boolean',
        ];
    }

    /** @return Attribute<?string, never> */
    protected function docketPhase(): Attribute
    {
        return Attribute::make(
            get: function () {
                $docketedOn = $this->timeline?->date_of_docket;

                if ($docketedOn === null) {
                    return null;
                }

                return $docketedOn->year === now()->year ? 'New' : 'Pending';
            },
        );
    }

    /** @return list<string> */
    public static function complexityWeightRules(): array
    {
        return ['required', 'integer', 'between:1,5'];
    }

    /** @return list<string|In> */
    public static function statusRulesFor(self $case): array
    {
        return ['required', 'string', 'max:255', Rule::in(array_keys(self::STATUS_COLOURS))];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_CLOSED);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isSupervisor()
            ? $query
            : $query->where('investigator_id', $user->id);
    }

    /**
     * @param  Builder<self>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<self>
     */
    public function scopeFilteredBy(Builder $query, array $filters): Builder
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $investigators = MultiValueFilter::positiveInts($filters['investigator_id'] ?? null);
        $statuses = MultiValueFilter::strings($filters['status'] ?? null);

        return $query
            ->when($investigators !== [], fn (Builder $q) => $q->whereIn('investigator_id', $investigators))
            ->when($statuses !== [], fn (Builder $q) => $q->whereIn('status', $statuses))
            ->when($from || $to, fn (Builder $q) => $q->whereHas('timeline', function (Builder $timeline) use ($from, $to) {
                if ($from) {
                    $timeline->where('date_of_docket', '>=', CaseDeadlineService::inclusiveStartDate($from));
                }

                if ($to) {
                    $timeline->where('date_of_docket', '<', CaseDeadlineService::exclusiveEndDate($to));
                }
            }));
    }

    /**
     * Keep the OR group inside one closure so chained scopeVisibleTo() boundaries hold.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('docket_no', 'like', $like)
                ->orWhere('case_title', 'like', $like);

            foreach (['victims', 'respondents', 'complainants'] as $relation) {
                $q->orWhereHas($relation, fn (Builder $people) => $people->where('name', 'like', $like));
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function investigator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'investigator_id');
    }

    /** @return HasOne<CaseTimeline, $this> */
    public function timeline(): HasOne
    {
        return $this->hasOne(CaseTimeline::class, 'case_id');
    }

    /** @return HasMany<Victim, $this> */
    public function victims(): HasMany
    {
        return $this->hasMany(Victim::class, 'case_id');
    }

    /** @return HasMany<Respondent, $this> */
    public function respondents(): HasMany
    {
        return $this->hasMany(Respondent::class, 'case_id');
    }

    /** @return HasMany<Complainant, $this> */
    public function complainants(): HasMany
    {
        return $this->hasMany(Complainant::class, 'case_id');
    }

    /** @return HasMany<AuditLog, $this> */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'case_id');
    }
}
