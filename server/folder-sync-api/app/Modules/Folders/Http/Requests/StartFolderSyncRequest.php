<?php

namespace App\Modules\Folders\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StartFolderSyncRequest extends FormRequest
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
            'files' => ['present', 'array'],
            'files.*.path' => ['required', 'string', 'max:2048'],
            'files.*.sha256' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
            'files.*.size' => ['required', 'integer', 'min:0'],
            'files.*.modified_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
