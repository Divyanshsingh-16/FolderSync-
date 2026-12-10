<?php

namespace App\Modules\Tally\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTallyCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'device_id' => ['required', 'string', 'uuid', 'exists:devices,uuid'],
            'data_path' => ['required', 'string', 'max:2048'],
            'tally_version' => ['sometimes', 'nullable', 'string', 'max:50'],
            'preferred_capture_method' => [
                'sometimes',
                Rule::in(['vss', 'strict_closed', 'verified_native_export', 'plain_folder']),
            ],
            'metadata_json' => ['sometimes', 'nullable', 'array'],
        ];
    }
}
