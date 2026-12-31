<?php

namespace App\Http\Requests;

use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Services\CaseDeadlineService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCaseTimelineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(
            collect($this->only(array_keys($this->rules())))
                ->map(fn ($value) => is_string($value) && trim($value) === '' ? null : $value)
                ->all()
        );
    }

    /**
     * Evaluate recalculated unchanged defaults without mutating request input flashed to _old_input on error.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        $data = parent::validationData();
        $case = $this->route('case');

        if ($case instanceof CaseModel && is_string($data['date_of_docket'] ?? null)) {
            return CaseDeadlineService::recalculateUnchangedDefaults(
                $case->timeline,
                $data['date_of_docket'],
                $case->is_torture_case,
                $data
            );
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $chronology = CaseTimeline::chronologyRules();

        return [
            'lock_version' => ['required', 'integer', 'min:0'],
            'reason' => [$this->user()->isSupervisor() ? 'required' : 'nullable', 'string', 'max:500'],
            'torture_extension_granted' => ['sometimes', 'boolean'],
            'extension_note' => ['nullable', 'string', 'max:500'],
            'extension_60th_days' => ['missing'],
            'date_of_docket' => ['required', 'date'],

            'date_submission_rop' => array_merge(['nullable', 'date'], $chronology['date_submission_rop']),
            'extension_30_days' => array_merge(['nullable', 'date'], $chronology['extension_30_days']),
            'submission_60th_day' => array_merge(['nullable', 'date'], $chronology['submission_60th_day']),
            'date_submission_60th_day_rorp' => array_merge(['nullable', 'date'], $chronology['submission_60th_day']),
            'submission_120th_day' => array_merge(['nullable', 'date'], $chronology['submission_120th_day']),
            'target_date_fir' => array_merge(['nullable', 'date'], $chronology['target_date_fir']),
            'date_fir_submitted' => array_merge(['nullable', 'date'], $chronology['date_fir_submitted']),
            'date_extension_30_days_requested' => array_merge(['nullable', 'date'], $chronology['date_extension_30_days_requested']),
            'date_submission_120th_day_rop' => array_merge(['nullable', 'date'], $chronology['date_submission_120th_day_rop']),

            // Stores a recipient name despite the column name, not a date.
            'date_submitted_to' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'date_of_docket' => __('date of docket'),
            'date_submission_rop' => __('date of submission (ROP)'),
            'extension_30_days' => __('30-day extension'),
            'submission_60th_day' => __('submission (60th day)'),
            'date_submission_60th_day_rorp' => __('submission (60th day RORP)'),
            'submission_120th_day' => __('submission (120th day)'),
            'target_date_fir' => __('target date (FIR)'),
            'date_fir_submitted' => __('date FIR submitted'),
            'date_submitted_to' => __('submitted to'),
            'date_extension_30_days_requested' => __('30-day extension request date'),
            'date_submission_120th_day_rop' => __('120th-day ROP submission date'),
        ];
    }
}
