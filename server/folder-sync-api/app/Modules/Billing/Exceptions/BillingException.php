<?php

namespace App\Modules\Billing\Exceptions;

use RuntimeException;

class BillingException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode, int $status = 422)
    {
        parent::__construct($message, $status);
    }
}
