<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

final class UsageSummary
{
    /**
     * @param list<string> $models
     * @param list<UsageDay> $days
     */
    public function __construct(
        public readonly int $tokens,
        public readonly float $cost,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly int $cachedInputTokens,
        public readonly array $models,
        public readonly array $days,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            tokens: Arr::int($data, 'tokens'),
            cost: Arr::float($data, 'cost'),
            inputTokens: Arr::int($data, 'input_tokens'),
            outputTokens: Arr::int($data, 'output_tokens'),
            cachedInputTokens: Arr::int($data, 'cached_input_tokens'),
            models: Arr::strings($data, 'models'),
            days: array_map(
                static fn (array $day): UsageDay => UsageDay::fromArray($day),
                Arr::objects($data, 'days'),
            ),
        );
    }
}
