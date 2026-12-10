<?php

namespace App\Modules\Folders\Http\Requests;

use App\Modules\Folders\Enums\ConflictResolution;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ResolveConflictRequest extends FormRequest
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
            'resolution' => ['required', Rule::enum(ConflictResolution::class)],
        ];
    }
}
