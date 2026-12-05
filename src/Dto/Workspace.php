<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

/**
 * A registered Bee workspace.
 */
final class Workspace
{
    /**
     * @param list<string> $directories
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly array $directories,
    ) {
    }

    /**
     * Hydrate a workspace from `GET /v1/workspaces` or a create response.
     *
     * @param array<string, mixed> $data
     */
    public static function fromApi(array $data): self
    {
        return self::fromArray($data);
    }

    /**
     * Hydrate a workspace from the CLI JSON shapes (`workspaces` entries and
     * `workspace_created`). The CLI does not expose the stored id, so the name
     * is used as the addressable id; `deleteWorkspace()` accepts either.
     *
     * @param array<string, mixed> $data
     */
    public static function fromCli(array $data): self
    {
        return self::fromArray($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function fromArray(array $data): self
    {
        $name = Arr::string($data, 'name');
        $directories = Arr::strings($data, 'directories');

        if ($directories === []) {
            $path = Arr::string($data, 'path');

            if ($path !== '') {
                $directories = [$path];
            }
        }

        return new self(
            id: Arr::firstString($data, ['id'], $name),
            name: $name,
            directories: array_values($directories),
        );
    }
}
