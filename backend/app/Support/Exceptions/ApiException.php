<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

use RuntimeException;

final class ApiException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly string $errorCode,
        public readonly array $errors = [],
    ) {
        parent::__construct($message);
    }

    public static function conflict(string $message, string $errorCode = 'VERSION_CONFLICT'): self
    {
        return new self($message, 409, $errorCode);
    }
}
