<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Internal;

use JsonException;

/**
 * JSON decoding helpers for command output and HTTP bodies.
 *
 * @internal
 */
final class Json
{
    /**
     * @return array<string, mixed>|null
     */
    public static function tryObject(string $raw): ?array
    {
        $raw = trim($raw);

        if ($raw === '') {
            return null;
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Decode a document that can be either one JSON object or a sequence of
     * newline-delimited JSON objects.
     *
     * @return list<array<string, mixed>>
     */
    public static function objects(string $raw): array
    {
        $raw = trim($raw);

        if ($raw === '') {
            return [];
        }

        $whole = self::tryObject($raw);

        if ($whole !== null) {
            return [$whole];
        }

        $objects = [];

        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $object = self::tryObject($line);

            if ($object !== null) {
                $objects[] = $object;
            }
        }

        return $objects;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function encode(array $payload): string
    {
        try {
            return json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
        } catch (JsonException $exception) {
            throw new \InvalidArgumentException(
                'Could not encode the request payload as JSON: ' . $exception->getMessage(),
                0,
                $exception,
            );
        }
    }
}
