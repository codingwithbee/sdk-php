<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

final class CompactionModel
{
    public function __construct(
        public readonly string $provider,
        public readonly string $model,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(
        array $data,
        string $fallbackProvider = '',
        string $fallbackModel = '',
    ): self {
        $settings = Arr::object($data, 'settings');
        $source = $settings !== [] ? $settings : $data;

        return new self(
            provider: Arr::firstString(
                $source,
                ['compaction_provider', 'provider'],
                $fallbackProvider,
            ),
            model: Arr::firstString(
                $source,
                ['compaction_model', 'model'],
                $fallbackModel,
            ),
        );
    }
}
