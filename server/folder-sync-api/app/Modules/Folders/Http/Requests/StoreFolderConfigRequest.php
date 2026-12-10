<?php

namespace App\Modules\Folders\Http\Requests;

use App\Modules\Folders\Enums\ConflictPolicy;
use App\Modules\Folders\Enums\FolderMode;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreFolderConfigRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'path' => ['required', 'string', 'max:4096'],
            'mode' => ['required', Rule::enum(FolderMode::class)],
            'device_id' => ['sometimes', 'nullable', 'string', 'uuid', 'exists:devices,uuid'],
            'include_rules' => ['sometimes', 'array'],
            'exclude_rules' => ['sometimes', 'array'],
            'extension_filters' => ['sometimes', 'array'],
            'conflict_policy' => ['sometimes', Rule::enum(ConflictPolicy::class)],
            'enabled' => ['sometimes', 'boolean'],
            'cron_expression' => ['sometimes', 'nullable', 'string', 'max:100'],
            'timezone' => ['sometimes', 'string', 'timezone'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['path', 'cron_expression'])) {
                    return;
                }

                $path = (string) $this->input('path');

                if (str_contains($path, '..') || preg_match('/[\x00-\x1F]/', $path)) {
                    $validator->errors()->add('path', 'The folder path must be an absolute path without traversal segments.');
                }

                $cron = $this->input('cron_expression');
                if (is_string($cron) && ! preg_match('/^\d{1,2}\s+\d{1,2}\s+\*\s+\*\s+\*$/', $cron)) {
                    $validator->errors()->add('cron_expression', 'Use the supported format "HH MM * * *".');
                }
            },
        ];
    }
}
