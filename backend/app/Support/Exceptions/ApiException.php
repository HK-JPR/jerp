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

    public static function notFound(string $message = 'Resource not found.', string $errorCode = 'NOT_FOUND'): self
    {
        return new self($message, 404, $errorCode);
    }

    public static function forbidden(string $message = 'This action is unauthorized.', string $errorCode = 'FORBIDDEN'): self
    {
        return new self($message, 403, $errorCode);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function unprocessable(
        string $message,
        string $errorCode = 'VALIDATION_ERROR',
        array $errors = [],
    ): self {
        return new self($message, 422, $errorCode, $errors);
    }
}
