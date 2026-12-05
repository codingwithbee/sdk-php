<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

/**
 * Minimal chat identity returned by the SDK surface.
 */
final class Chat
{
    public function __construct(
        public readonly string $id,
        public readonly string $workspaceId,
        public readonly string $title,
    ) {
    }

    /**
     * Hydrate a chat from a summary or a chat-detail response.
     *
     * @param array<string, mixed> $data
     */
    public static function fromApi(array $data, string $fallbackWorkspaceId = ''): self
    {
        if (isset($data['conversation']) && is_array($data['conversation'])) {
            $conversation = $data['conversation'];
            $workspaceId = Arr::string($conversation, 'workspace_id');

            if ($workspaceId === '') {
                $workspaceId = Arr::string($data, 'workspace_id', $fallbackWorkspaceId);
            }

            return new self(
                id: Arr::string($conversation, 'id'),
                workspaceId: $workspaceId,
                title: Arr::string($conversation, 'title'),
            );
        }

        return new self(
            id: Arr::string($data, 'id'),
            workspaceId: Arr::firstString($data, ['workspace_id', 'workspace'], $fallbackWorkspaceId),
            title: Arr::string($data, 'title'),
        );
    }

    /**
     * Hydrate a chat from the CLI JSON shapes.
     *
     * @param array<string, mixed> $data
     */
    public static function fromCli(array $data, string $fallbackWorkspaceId = ''): self
    {
        if (isset($data['conversation']) && is_array($data['conversation'])) {
            $conversation = $data['conversation'];
            $workspaceId = Arr::firstString(
                $conversation,
                ['workspace_id', 'project', 'workspace'],
                Arr::string($data, 'workspace', $fallbackWorkspaceId),
            );

            return new self(
                id: Arr::string($conversation, 'id'),
                workspaceId: $workspaceId,
                title: Arr::string($conversation, 'title'),
            );
        }

        return new self(
            id: Arr::string($data, 'id'),
            workspaceId: Arr::firstString(
                $data,
                ['workspace_id', 'workspace', 'project'],
                $fallbackWorkspaceId,
            ),
            title: Arr::string($data, 'title'),
        );
    }
}
