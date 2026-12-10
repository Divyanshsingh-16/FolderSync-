<?php

namespace App\Modules\Folders\Support;

/**
 * Manifest paths are supplied by the desktop/agent and are always relative.
 * They are never trusted as filesystem paths on the server.
 */
final class RelativePath
{
    public static function isValid(mixed $path): bool
    {
        if (! is_string($path) || $path === '' || strlen($path) > 2048) {
            return false;
        }

        if (str_starts_with($path, '/') || str_starts_with($path, '\\') || str_contains($path, '\\')) {
            return false;
        }

        if (preg_match('/[\x00-\x1F]/', $path)) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }
}
