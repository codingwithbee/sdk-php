<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Exception;

/**
 * Base class for every error raised by the SDK.
 *
 * `getCode()` mirrors `status()` so generic exception handling can use the
 * HTTP status (API) or the process exit code (CLI). `errorCode()` exposes the
 * stable machine-readable code.
 */
class BeeException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly string $errorCode = 'error',
        public readonly mixed $details = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * Alias for errorCode(), matching SDKs that expose an error `code`.
     */
    public function code(): string
    {
        return $this->errorCode;
    }

    public function getStatusCode(): int
    {
        return $this->status;
    }

    public function details(): mixed
    {
        return $this->details;
    }
}
