<?php

namespace App\Exceptions;

use Exception;

class ApiException extends Exception
{
    /**
     * @param  array<string, array<int, string>>  $fields
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly array $fields = [],
    ) {
        parent::__construct($message);
    }

    /**
     * @param  array<string, array<int, string>>  $fields
     */
    public static function make(string $code, string $message, int $status, array $fields = []): self
    {
        return new self($code, $message, $status, $fields);
    }

    public static function notFound(string $message = 'The requested resource was not found.'): self
    {
        return new self('not_found', $message, 404);
    }

    public static function forbidden(string $message = 'You are not allowed to perform this action.'): self
    {
        return new self('forbidden', $message, 403);
    }

    public static function planLimit(string $message): self
    {
        return new self('plan_limit', $message, 402);
    }
}
