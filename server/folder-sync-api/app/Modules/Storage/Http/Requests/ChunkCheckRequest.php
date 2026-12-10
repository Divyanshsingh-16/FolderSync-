<?php

namespace App\Modules\Storage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChunkCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sha256' => ['required', 'array', 'max:500'],
            'sha256.*' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
        ];
    }
}
