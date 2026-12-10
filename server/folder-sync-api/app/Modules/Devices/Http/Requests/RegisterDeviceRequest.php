<?php

namespace App\Modules\Devices\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->currentAccessToken()?->can('device:register') ?? false;
    }

    public function rules(): array
    {
        return [
            'device_name' => ['required', 'string', 'max:255'],
            'machine_fingerprint_hash' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/i'],
            'os_version' => ['sometimes', 'nullable', 'string', 'max:100'],
            'client_version' => ['sometimes', 'nullable', 'string', 'max:50'],
            'tenant_uuid' => ['sometimes', 'required', 'string', 'uuid', 'exists:tenants,uuid'],
            'reregister' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('machine_fingerprint_hash')) {
            $this->merge([
                'machine_fingerprint_hash' => strtolower((string) $this->input('machine_fingerprint_hash')),
            ]);
        }
    }
}
