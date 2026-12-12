<?php

namespace App\Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRetentionPolicyRequest extends FormRequest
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
            'daily_count' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'weekly_count' => ['sometimes', 'integer', 'min:0', 'max:260'],
            'monthly_count' => ['sometimes', 'integer', 'min:0', 'max:120'],
            'max_age_days' => ['sometimes', 'integer', 'min:1', 'max:3650'],
        ];
    }
}
