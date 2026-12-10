<?php

namespace App\Modules\Tally\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartTallyBackupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'capture_method' => [
                'sometimes',
                Rule::in(['vss', 'strict_closed', 'verified_native_export', 'plain_folder']),
            ],
            'tally_closed_attested' => ['sometimes', 'boolean'],
            'activity_detected' => ['required', 'boolean'],
            'device_id' => ['sometimes', 'nullable', 'string', 'uuid', 'exists:devices,uuid'],
            'name' => ['sometimes', 'string', 'max:255'],
            'idempotency_key' => ['sometimes', 'string', 'uuid'],
        ];
    }
}
