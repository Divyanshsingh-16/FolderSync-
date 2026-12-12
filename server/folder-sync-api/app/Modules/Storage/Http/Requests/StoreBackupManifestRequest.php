<?php

namespace App\Modules\Storage\Http\Requests;

use App\Modules\Folders\Support\RelativePath;
use Illuminate\Foundation\Http\FormRequest;

class StoreBackupManifestRequest extends FormRequest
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
        $maxFile = (int) config('foldersync.storage.max_file_bytes');
        $maxChunk = (int) config('foldersync.storage.max_chunk_bytes');

        return [
            'files' => ['required', 'array', 'min:1', 'max:10000'],
            'files.*.path' => ['required', 'string', 'max:2048'],
            'files.*.sha256' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
            'files.*.size' => ['required', 'integer', 'min:0', 'max:'.$maxFile],
            'files.*.modified_at' => ['sometimes', 'nullable', 'string', 'max:50'],
            'files.*.chunks' => ['required', 'array', 'min:1', 'max:10000'],
            'files.*.chunks.*.sha256' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
            'files.*.chunks.*.size' => ['required', 'integer', 'min:1', 'max:'.$maxChunk],
        ];
    }

    /**
     * Normalised manifest entries in the shape SnapshotService::commit expects.
     *
     * @return array<int, array<string, mixed>>
     */
    public function entries(): array
    {
        $entries = [];

        foreach ($this->validated('files') as $file) {
            $path = $file['path'];

            if (! RelativePath::isValid($path)) {
                $this->failedValidation($this->validator);
            }

            $chunks = array_map(static fn (array $chunk): array => [
                'sha256' => $chunk['sha256'],
                'size' => (int) $chunk['size'],
            ], $file['chunks']);

            if (array_sum(array_column($chunks, 'size')) !== (int) $file['size']) {
                $this->failedValidation($this->validator);
            }

            $entries[] = [
                'path' => $path,
                'entry_type' => 'file',
                'size' => (int) $file['size'],
                'sha256' => $file['sha256'],
                'modified_at' => $file['modified_at'] ?? null,
                'chunks' => $chunks,
            ];
        }

        return $entries;
    }
}
