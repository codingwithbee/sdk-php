<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

/**
 * One `bee.stream` v1 envelope.
 *
 * `$data` is the complete decoded event object, so protocol fields that the
 * SDK does not model yet remain available. `$type` mirrors `data['type']`.
 */
final class StreamEvent
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public readonly string $type,
        public readonly array $data,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $type = Arr::string($data, 'type', 'unknown');

        if (!isset($data['type'])) {
            $data['type'] = $type;
        }

        return new self($type, $data);
    }

    public function isDone(): bool
    {
        return $this->type === 'done';
    }

    public function isError(): bool
    {
        return $this->type === 'error';
    }

    public function isTextDelta(): bool
    {
        return $this->type === 'message_delta';
    }

    public function message(): ?string
    {
        $text = Arr::string($this->data, 'text');

        if ($text !== '') {
            return $text;
        }

        $message = Arr::string($this->data, 'message');

        return $message !== '' ? $message : null;
    }

    public function sequence(): ?int
    {
        return Arr::nullableInt($this->data, 'sequence');
    }
}
