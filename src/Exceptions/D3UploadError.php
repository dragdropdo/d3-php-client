<?php

namespace D3\Exceptions;

/**
 * Upload-specific error
 */
class D3UploadError extends D3ClientError
{
    public function __construct(string $message, $details = null)
    {
        parent::__construct($message, null, null, $details);
    }
}

