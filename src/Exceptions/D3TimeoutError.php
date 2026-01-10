<?php

namespace D3\Exceptions;

/**
 * Timeout error (from polling)
 */
class D3TimeoutError extends D3ClientError
{
    public function __construct(string $message = "Operation timed out")
    {
        parent::__construct($message);
    }
}

