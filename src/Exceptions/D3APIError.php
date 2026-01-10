<?php

namespace D3\Exceptions;

/**
 * Error returned by the API
 */
class D3APIError extends D3ClientError
{
    public function __construct(
        string $message,
        int $statusCode,
        ?int $code = null,
        $details = null
    ) {
        parent::__construct($message, $statusCode, $code, $details);
    }
}

