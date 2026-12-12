<?php

namespace App\Modules\Folders\Http\Requests;

use App\Modules\Folders\Support\RelativePath;
use Illuminate\Foundation\Http\FormRequest;

class CompleteFolderSyncRequest extends FormRequest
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
            'uploaded' => ['sometimes', 'array'],
            'uploaded.*' => ['string'],
            'downloaded' => ['sometimes', 'array'],
            'downloaded.*' => ['string'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public function uploadedPaths(): array
    {
        return $this->validPaths($this->validated('uploaded'));
    }

    /**
     * @return array<int, string>
     */
    public function downloadedPaths(): array
    {
        return $this->validPaths($this->validated('downloaded'));
    }

    /**
     * @return array<int, string>
     */
    private function validPaths(mixed $paths): array
    {
        if (! is_array($paths)) {
            return [];
        }

        return array_values(array_filter($paths, static fn (mixed $path): bool => RelativePath::isValid($path)));
    }
}
