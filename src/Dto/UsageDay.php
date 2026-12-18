<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

final class UsageDay
{
    /**
     * @param array<string, UsageModel> $models
     */
    public function __construct(
        public readonly string $date,
        public readonly int $tokens,
        public readonly float $cost,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly int $cachedInputTokens,
        public readonly array $models,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $models = [];

        foreach (Arr::object($data, 'models') as $name => $entry) {
            if (is_array($entry)) {
                $models[(string) $name] = UsageModel::fromArray($entry);
            }
        }

        return new self(
            date: Arr::string($data, 'date'),
            tokens: Arr::int($data, 'tokens'),
            cost: Arr::float($data, 'cost'),
            inputTokens: Arr::int($data, 'input_tokens'),
            outputTokens: Arr::int($data, 'output_tokens'),
            cachedInputTokens: Arr::int($data, 'cached_input_tokens'),
            models: $models,
        );
    }
}
