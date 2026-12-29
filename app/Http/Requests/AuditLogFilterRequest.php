<?php

namespace App\Http\Requests;

use App\Models\AuditLog;
use App\Support\MultiValueFilter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditLogFilterRequest extends FormRequest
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
            'user_id' => ['nullable', MultiValueFilter::eachItemRule(
                ['integer', 'exists:users,id'],
                __('acting user')
            )],
            'action' => ['nullable', MultiValueFilter::eachItemRule(
                ['string', Rule::in(AuditLog::ACTIONS)],
                __('action')
            )],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'user_id' => __('acting user'),
            'from' => __('date from'),
            'to' => __('date to'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $validated = $this->validated();
        $result = [];

        $users = MultiValueFilter::collapse(MultiValueFilter::positiveInts($validated['user_id'] ?? []));
        if ($users !== null) {
            $result['user_id'] = $users;
        }

        $actions = MultiValueFilter::collapse(MultiValueFilter::strings($validated['action'] ?? []));
        if ($actions !== null) {
            $result['action'] = $actions;
        }

        if (! empty($validated['from'])) {
            $result['from'] = $validated['from'];
        }
        if (! empty($validated['to'])) {
            $result['to'] = $validated['to'];
        }

        return $result;
    }
}
