<?php

namespace D3\Exceptions;

/**
 * Client-side validation error
 */
class D3ValidationError extends D3ClientError
{
    public function __construct(string $message, $details = null)
    {
        parent::__construct($message, 400, null, $details);
    }
}

