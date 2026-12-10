<?php

namespace App\Http\Api;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An API error with a stable, machine-readable code, rendered by ApiErrors as
 * {"error": {"code": ..., "message": ...}}.
 */
final class ApiException extends HttpException
{
    public function __construct(int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($status, $message);
    }

    public static function forbidden(string $code, string $message): self
    {
        return new self(403, $code, $message);
    }

    public static function badRequest(string $code, string $message): self
    {
        return new self(400, $code, $message);
    }
}
