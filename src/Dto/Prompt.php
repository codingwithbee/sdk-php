<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

/**
 * A complete prompt, including its body.
 */
final class Prompt
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $prompt,
        public readonly bool $isProtected,
        public readonly bool $builtin,
        public readonly string $updatedAt,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            key: Arr::string($data, 'key'),
            label: Arr::string($data, 'label'),
            prompt: Arr::string($data, 'prompt'),
            isProtected: Arr::bool($data, 'is_protected'),
            builtin: Arr::bool($data, 'builtin'),
            updatedAt: Arr::string($data, 'updated_at'),
        );
    }
}
