<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

class StudentAccessDeniedException extends HttpException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?int $studentId = null,
        public readonly ?int $resourceId = null,
        public readonly ?string $detail = null,
    ) {
        parent::__construct(403, $message);
    }
}
