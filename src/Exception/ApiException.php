<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Exception;

use CodingWithBee\Bee\Internal\Arr;

/**
 * An HTTP-level or protocol-level failure from the Bee API.
 */
final class ApiException extends BeeException
{
    public function __construct(
        string $message,
        int $status,
        string $errorCode = 'api_error',
        mixed $details = null,
        public readonly ?string $body = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $errorCode, $details, $previous);
    }

    /**
     * Build an exception from a non-2xx response body.
     *
     * The API normally returns `{"code","message","details"}`; the parser also
     * accepts a nested `{"error": {...}}` envelope and plain-text bodies.
     */
    public static function fromResponse(int $status, string $body, ?string $reason = null): self
    {
        $decoded = json_decode($body, true);
        $payload = is_array($decoded) ? $decoded : [];

        if (isset($payload['error']) && is_array($payload['error'])) {
            $payload = $payload['error'];
        }

        $code = Arr::string($payload, 'code', 'http_error');
        $message = Arr::string($payload, 'message');

        if ($message === '') {
            $message = trim($body);

            if ($message === '' || str_starts_with($message, '{')) {
                $message = sprintf(
                    'Bee API request failed with HTTP %d%s.',
                    $status,
                    $reason !== null && trim($reason) !== '' ? ' ' . trim($reason) : '',
                );
            }
        }

        $details = $payload['details'] ?? null;

        return new self($message, $status, $code, $details, $body);
    }

    /**
     * The raw HTTP response body, when one was returned.
     */
    public function body(): ?string
    {
        return $this->body;
    }
}
