<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

/**
 * Final result of an update operation.
 */
final class UpdateResult
{
    public function __construct(
        public readonly bool $updated,
        public readonly bool $restartRequired,
        public readonly ?string $version,
        public readonly ?string $message = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $message = $data['message'] ?? null;

        return new self(
            updated: Arr::bool($data, 'updated', Arr::bool($data, 'ok')),
            restartRequired: Arr::bool(
                $data,
                'restart_required',
                Arr::bool($data, 'restartRequired'),
            ),
            version: self::nullableNonEmpty($data['version'] ?? null),
            message: is_string($message) && $message !== '' ? $message : null,
        );
    }

    private static function nullableNonEmpty(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
