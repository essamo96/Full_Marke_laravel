<?php

namespace App\Services\Video;

use RuntimeException;

class HlsTranscodeException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $retryable = true,
    ) {
        parent::__construct($message);
    }

    public static function fatal(string $message): self
    {
        return new self($message, retryable: false);
    }
}
