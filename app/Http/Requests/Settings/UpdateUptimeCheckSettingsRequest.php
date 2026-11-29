<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUptimeCheckSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_admin;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'minimum_check_interval' => ['required', 'integer', 'min:0', 'max:60'],
            'default_check_interval' => ['required', 'integer', 'min:1', 'max:60'],
        ];
    }

    /**
     * Get custom error messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'minimum_check_interval.min' => 'Minimum interval cannot be less than 0 minutes.',
            'minimum_check_interval.max' => 'Minimum interval cannot exceed 60 minutes.',
            'default_check_interval.min' => 'Default interval must be at least 1 minute.',
            'default_check_interval.max' => 'Default interval cannot exceed 60 minutes.',
        ];
    }
}
