<?php

namespace App\Modules\Tally\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTallyRestoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'snapshot_uuid' => ['required', 'string', 'uuid'],
            'mode' => ['required', Rule::in(['alternate', 'original'])],
            'target_path' => ['required', 'string', 'max:2048'],
            'device_id' => ['sometimes', 'nullable', 'string', 'uuid', 'exists:devices,uuid'],
            'tally_closed_attested' => ['required', 'boolean'],
            'warn_acknowledged' => ['required', 'accepted'],
        ];
    }
}
