<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

/**
 * Result of a non-streaming prompt turn.
 */
final class MessageResult
{
    /**
     * @param list<StreamEvent> $events
     */
    public function __construct(
        public readonly string $chatId,
        public readonly string $text,
        public readonly array $events,
    ) {
    }

    /**
     * Hydrate the API `SendMessageResponse`.
     *
     * @param array<string, mixed> $data
     */
    public static function fromApi(array $data, string $fallbackChatId = ''): self
    {
        $events = [];

        foreach (Arr::objects($data, 'events') as $event) {
            $events[] = StreamEvent::fromArray($event);
        }

        return new self(
            chatId: Arr::firstString($data, ['chat', 'chat_id'], $fallbackChatId),
            text: Arr::string($data, 'text'),
            events: $events,
        );
    }

    /**
     * Build a result from the events emitted by `bee-gui --prompt --json`.
     *
     * @param list<StreamEvent> $events
     */
    public static function fromCli(string $chatId, array $events, string $text): self
    {
        foreach ($events as $event) {
            if ($event->isDone()) {
                $reported = Arr::string($event->data, 'chat');

                if ($reported !== '') {
                    $chatId = $reported;
                }
            }
        }

        return new self($chatId, $text, $events);
    }

    public function doneEvent(): ?StreamEvent
    {
        for ($index = count($this->events) - 1; $index >= 0; $index--) {
            if ($this->events[$index]->isDone()) {
                return $this->events[$index];
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function eventTypes(): array
    {
        return array_map(static fn (StreamEvent $event): string => $event->type, $this->events);
    }
}
