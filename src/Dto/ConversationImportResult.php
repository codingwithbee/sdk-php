<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

final class ConversationImportResult
{
    public function __construct(
        public readonly string $chatId,
        public readonly string $format,
        public readonly int $imported,
        public readonly int $skipped,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $fallbackChatId = ''): self
    {
        return new self(
            chatId: Arr::firstString($data, ['chat_id'], $fallbackChatId),
            format: Arr::string($data, 'format'),
            imported: Arr::int($data, 'imported'),
            skipped: Arr::int($data, 'skipped'),
        );
    }
}
