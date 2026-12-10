<?php

namespace App\Modules\Storage\Exceptions;

use RuntimeException;

class StorageException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'storage_error', int $status = 422)
    {
        parent::__construct($message, $status);
    }
}
