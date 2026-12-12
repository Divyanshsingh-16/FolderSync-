<?php

namespace Tests\Unit\Folders;

use App\Modules\Folders\Support\RelativePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RelativePathTest extends TestCase
{
    #[DataProvider('invalidPaths')]
    public function test_rejects_unsafe_paths(mixed $path): void
    {
        $this->assertFalse(RelativePath::isValid($path));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidPaths(): array
    {
        return [
            'parent traversal' => ['../escape.dat'],
            'embedded traversal' => ['company/../escape.dat'],
            'empty segment' => ['company//escape.dat'],
            'absolute' => ['/escape.dat'],
            'backslash' => ['C:\\Data\\escape.dat'],
            'control character' => ["bad\x00name.dat"],
            'too long' => [str_repeat('a', 2049)],
            'non string' => [null],
        ];
    }

    #[DataProvider('validPaths')]
    public function test_accepts_legitimate_relative_paths(string $path): void
    {
        $this->assertTrue(RelativePath::isValid($path));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validPaths(): array
    {
        return [
            'file' => ['ledger.dat'],
            'nested' => ['company/ledger.dat'],
            'deeply nested' => ['company/sub/ledger.dat'],
            'maximum length' => [str_repeat('a', 2048)],
        ];
    }
}
