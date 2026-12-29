<?php

declare(strict_types=1);

namespace App\Modules\Core\Auth\Exceptions;

use RuntimeException;

final class AuthFlowException extends RuntimeException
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
}
