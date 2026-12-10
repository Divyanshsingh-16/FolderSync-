<?php

namespace App\Modules\Storage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBackupJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'device_id' => ['sometimes', 'nullable', 'string', 'uuid', 'exists:devices,uuid'],
            'expected_files' => ['sometimes', 'integer', 'min:0'],
            'expected_bytes' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
