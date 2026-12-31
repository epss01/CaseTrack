<?php

namespace App\Http\Requests;

use App\Models\CaseModel;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;

class StoreCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'complainants' => $this->withoutBlankRows($this->input('complainants')),
            'victims' => $this->withoutBlankRows($this->input('victims')),
            'respondents' => $this->withoutBlankRows($this->input('respondents')),
        ]);

        if (! $this->user()->isSupervisor()) {
            $this->merge(['investigator_id' => $this->user()->id]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return static::intakeRules();
    }

    /**
     * @return array<string, mixed>
     */
    public static function intakeRules(): array
    {
        return [
            'docket_no' => ['required', 'string', 'max:255', 'unique:cases,docket_no'],
            'case_title' => ['required', 'string', 'max:255'],
            'case_type' => ['nullable', 'string', 'max:255'],
            'incident_details' => ['required', 'string'],
            'action_taken' => ['nullable', 'string', 'max:5000'],
            'source_info' => ['nullable', 'string', 'max:255'],
            'complexity_weight' => CaseModel::complexityWeightRules(),
            'is_torture_case' => ['required', 'boolean'],
            'date_of_docket' => ['required', 'date'],
            'investigator_id' => ['required', 'integer', Role::assignableInvestigatorRule()],
            'complainants' => ['nullable', 'array'],
            'victims' => ['required', 'array', 'min:1'],
            'respondents' => ['required', 'array', 'min:1'],
        ] + static::peopleRules();
    }

    public static function peopleRules(): array
    {
        return [
            'complainants.*.name' => ['required', 'string', 'max:255'],
            'victims.*.name' => ['required', 'string', 'max:255'],
            'victims.*.age' => ['nullable', 'integer', 'min:0', 'max:255'],
            'victims.*.status' => ['required', 'string', 'max:255'],
            'victims.*.sector' => ['required', 'string', 'max:255'],

            'respondents.*.name' => ['required', 'string', 'max:255'],
            'respondents.*.age' => ['nullable', 'integer', 'min:0', 'max:255'],
            'respondents.*.status' => ['nullable', 'string', 'max:255'],
            'respondents.*.sector' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'victims.required' => __('Record at least one victim.'),
            'victims.min' => __('Record at least one victim.'),
            'respondents.required' => __('Record at least one respondent.'),
            'respondents.min' => __('Record at least one respondent.'),
            'investigator_id.required' => __('Choose the investigator this case is assigned to.'),
            'investigator_id.exists' => __('The selected user is not an investigator who can be assigned cases.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'docket_no' => __('docket number'),
            'case_title' => __('case title'),
            'case_type' => __('case type'),
            'incident_details' => __('incident details'),
            'action_taken' => __('specific action taken'),
            'source_info' => __('source of information'),
            'complexity_weight' => __('complexity weight'),
            'is_torture_case' => __('torture case'),
            'date_of_docket' => __('date of docket'),
            'complainants.*.name' => __('complainant name'),
            'victims.*.name' => __('victim name'),
            'victims.*.age' => __('victim age'),
            'victims.*.status' => __('victim status'),
            'victims.*.sector' => __('victim sector'),
            'respondents.*.name' => __('respondent name'),
            'respondents.*.age' => __('respondent age'),
            'respondents.*.status' => __('respondent status'),
            'respondents.*.sector' => __('respondent sector'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function withoutBlankRows(mixed $rows): array
    {
        return collect(is_array($rows) ? $rows : [])
            ->reject(fn ($row) => collect((array) $row)
                ->every(fn ($value) => $value === null || trim((string) $value) === ''))
            ->values()
            ->all();
    }
}
