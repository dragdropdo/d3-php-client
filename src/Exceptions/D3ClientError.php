<?php

namespace D3\Exceptions;

use Exception;

/**
 * Base error class for D3 Client errors
 */
class D3ClientError extends Exception
{
    protected ?int $statusCode = null;
    protected ?int $errorCode = null;
    protected $details = null;

    public function __construct(
        string $message,
        ?int $statusCode = null,
        ?int $errorCode = null,
        $details = null
    ) {
        parent::__construct($message, 0, null);
        $this->statusCode = $statusCode;
        $this->errorCode = $errorCode;
        $this->details = $details;
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function getErrorCode(): ?int
    {
        return $this->errorCode;
    }

    public function getDetails()
    {
        return $this->details;
    }
}

