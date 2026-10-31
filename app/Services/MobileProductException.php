<?php

namespace App\Services;

use RuntimeException;

class MobileProductException extends RuntimeException
{
    public function __construct(public int $status, string $message)
    {
        parent::__construct($message);
    }
}
