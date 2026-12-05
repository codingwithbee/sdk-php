<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;
use CodingWithBee\Bee\Internal\Json;

/**
 * Versions reported by the selected backend.
 */
final class VersionInfo
{
    public function __construct(
        public readonly string $frontend,
        public readonly string $version,
        public readonly string $agentVersion,
        public readonly string $backend,
    ) {
    }

    /**
     * `GET /v1/version`.
     *
     * @param array<string, mixed> $data
     */
    public static function fromApi(array $data): self
    {
        return new self(
            frontend: 'bee-api',
            version: Arr::string($data, 'api_version'),
            agentVersion: Arr::string($data, 'agent_version'),
            backend: 'api',
        );
    }

    /**
     * Parse `bee-gui --version` output.
     *
     * The reference CLI prints `bee-gui 0.5.0 (agent 0.2.0)`. JSON is accepted
     * too so newer builds can adopt machine-readable output without breaking
     * the SDK.
     */
    public static function fromCli(string $output): self
    {
        $trimmed = trim($output);
        $data = Json::tryObject($trimmed);

        if ($data !== null) {
            return self::fromCliArray($data);
        }

        if (preg_match('/bee-gui\s+(\S+)\s+\(agent\s+([^)]+)\)/i', $trimmed, $matches) === 1) {
            return new self(
                frontend: 'bee-cli',
                version: trim($matches[1]),
                agentVersion: trim($matches[2]),
                backend: 'cli',
            );
        }

        throw new \InvalidArgumentException(
            'Could not parse the version output of bee-gui. Expected '
            . '"bee-gui <version> (agent <version>)".',
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromCliArray(array $data): self
    {
        return new self(
            frontend: Arr::string($data, 'frontend', 'bee-cli'),
            version: Arr::firstString($data, ['version', 'cli_version', 'frontend_version']),
            agentVersion: Arr::firstString($data, ['agent_version', 'agentVersion']),
            backend: 'cli',
        );
    }
}
