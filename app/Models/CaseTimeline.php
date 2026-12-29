<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property ?Carbon $date_of_docket
 * @property ?Carbon $date_submission_rop
 * @property ?Carbon $extension_30_days
 * @property ?Carbon $extension_60th_days
 * @property ?Carbon $submission_60th_day
 * @property ?Carbon $date_submission_60th_day_rorp
 * @property ?Carbon $submission_120th_day
 * @property ?Carbon $target_date_fir
 * @property ?Carbon $date_fir_submitted
 * @property ?Carbon $date_extension_30_days_requested
 * @property ?Carbon $date_submission_120th_day_rop
 */
class CaseTimeline extends Model
{
    use HasFactory;

    protected $fillable = [
        'case_id',
        'date_of_docket',
        'date_submission_rop',
        'extension_30_days',
        'extension_60th_days',
        'submission_60th_day',
        'date_submission_60th_day_rorp',
        'submission_120th_day',
        'target_date_fir',
        'date_fir_submitted',
        'date_submitted_to',
        'date_extension_30_days_requested',
        'date_submission_120th_day_rop',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'date_of_docket' => 'date',
            'date_submission_rop' => 'date',
            'extension_30_days' => 'date',
            'extension_60th_days' => 'date',
            'submission_60th_day' => 'date',
            'date_submission_60th_day_rorp' => 'date',
            'submission_120th_day' => 'date',
            'target_date_fir' => 'date',
            'date_fir_submitted' => 'date',
            'date_submitted_to' => 'encrypted',
            'date_extension_30_days_requested' => 'date',
            'date_submission_120th_day_rop' => 'date',
            'fir_snapshot_complexity' => 'integer',
            'fir_snapshot_victims_count' => 'integer',
            'fir_snapshot_respondents_count' => 'integer',
            'fir_snapshot_complainants_count' => 'integer',
        ];
    }

    /** @return array<string, list<string>> */
    public static function chronologyRules(): array
    {
        $after = ['after_or_equal:date_of_docket'];

        return [
            'date_submission_rop' => $after,
            'extension_30_days' => $after,
            'extension_60th_days' => $after,
            'submission_60th_day' => $after,
            'date_submission_60th_day_rorp' => $after,
            'submission_120th_day' => $after,
            'target_date_fir' => $after,
            'date_extension_30_days_requested' => $after,
            'date_submission_120th_day_rop' => $after,
            'date_fir_submitted' => $after,
        ];
    }

    /** @return BelongsTo<CaseModel, $this> */
    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }
}
