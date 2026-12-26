<?php

namespace App\Http\Requests;

use App\Models\Role;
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
            'investigator_id' => ['nullable', Role::investigatorRule()],
            'status' => ['nullable', 'string', 'max:255'],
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
        return array_filter($this->validated(), fn ($value) => $value !== null && $value !== '');
    }

    public function hasDateFilter(): bool
    {
        return isset($this->filters()['from']) || isset($this->filters()['to']);
    }
}
