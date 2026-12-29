<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Support\MultiValueFilter;
use Illuminate\Foundation\Http\FormRequest;

class ReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            // Loose rule (not assignableInvestigatorRule) so deactivated investigators remain filterable.
            'investigator_id' => ['nullable', MultiValueFilter::eachItemRule(
                ['integer', Role::investigatorRule()],
                __('investigator')
            )],
            'status' => ['nullable', MultiValueFilter::eachItemRule(
                ['string', 'max:255'],
                __('status')
            )],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'from' => __('date from'),
            'to' => __('date to'),
            'investigator_id' => __('investigator'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $validated = $this->validated();
        $result = [];

        if (! empty($validated['from'])) {
            $result['from'] = $validated['from'];
        }
        if (! empty($validated['to'])) {
            $result['to'] = $validated['to'];
        }

        $investigators = MultiValueFilter::collapse(MultiValueFilter::positiveInts($validated['investigator_id'] ?? []));
        if ($investigators !== null) {
            $result['investigator_id'] = $investigators;
        }

        $statuses = MultiValueFilter::collapse(MultiValueFilter::strings($validated['status'] ?? []));
        if ($statuses !== null) {
            $result['status'] = $statuses;
        }

        return $result;
    }

    public function hasDateFilter(): bool
    {
        return isset($this->filters()['from']) || isset($this->filters()['to']);
    }
}
