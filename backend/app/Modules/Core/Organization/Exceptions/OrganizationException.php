<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Exceptions;

use RuntimeException;

final class OrganizationException extends RuntimeException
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
