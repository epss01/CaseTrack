<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePerformanceRatingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('investigator')?->isInvestigator() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'performance_rating' => ['required', 'numeric', 'between:0.1,1.0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'performance_rating' => __('performance rating'),
        ];
    }
}
