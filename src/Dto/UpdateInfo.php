<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

/**
 * Normalized update check for the selected backend.
 */
final class UpdateInfo
{
    public function __construct(
        public readonly bool $available,
        public readonly string $frontend,
        public readonly string $currentVersion,
        public readonly string $latestVersion,
        public readonly string $currentAgentVersion,
        public readonly string $latestAgentVersion,
        public readonly ?string $downloadUrl = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $defaultFrontend = ''): self
    {
        $frontend = Arr::firstString($data, ['frontend'], $defaultFrontend);
        $currentVersion = Arr::firstString(
            $data,
            ['current_version', 'currentVersion', 'installed_version'],
        );
        $latestVersion = Arr::firstString(
            $data,
            ['latest_version', 'latestVersion', 'version'],
        );
        $currentAgentVersion = Arr::firstString(
            $data,
            ['current_agent_version', 'currentAgentVersion', 'installed_agent_version'],
        );
        $latestAgentVersion = Arr::firstString(
            $data,
            ['latest_agent_version', 'latestAgentVersion', 'agent_version'],
        );

        $computed = self::versionsDiffer($currentVersion, $latestVersion)
            || self::versionsDiffer($currentAgentVersion, $latestAgentVersion);

        return new self(
            available: array_key_exists('available', $data)
                ? Arr::bool($data, 'available')
                : $computed,
            frontend: $frontend,
            currentVersion: $currentVersion,
            latestVersion: $latestVersion,
            currentAgentVersion: $currentAgentVersion,
            latestAgentVersion: $latestAgentVersion,
            downloadUrl: self::nullableNonEmpty($data['download_url'] ?? $data['downloadUrl'] ?? null),
        );
    }

    /**
     * Fill in missing installed versions (used by the CLI backend when the
     * update-check payload omits them).
     */
    public function withCurrent(string $currentVersion, string $currentAgentVersion): self
    {
        $currentVersion = $currentVersion !== '' ? $currentVersion : $this->currentVersion;
        $currentAgentVersion = $currentAgentVersion !== ''
            ? $currentAgentVersion
            : $this->currentAgentVersion;

        $computed = self::versionsDiffer($currentVersion, $this->latestVersion)
            || self::versionsDiffer($currentAgentVersion, $this->latestAgentVersion);

        return new self(
            available: $this->available || $computed,
            frontend: $this->frontend,
            currentVersion: $currentVersion,
            latestVersion: $this->latestVersion,
            currentAgentVersion: $currentAgentVersion,
            latestAgentVersion: $this->latestAgentVersion,
            downloadUrl: $this->downloadUrl,
        );
    }

    public function frontendNeedsUpdate(): bool
    {
        return self::versionsDiffer($this->currentVersion, $this->latestVersion);
    }

    public function agentNeedsUpdate(): bool
    {
        return self::versionsDiffer($this->currentAgentVersion, $this->latestAgentVersion);
    }

    private static function versionsDiffer(string $current, string $latest): bool
    {
        return $current !== '' && $latest !== '' && $current !== $latest;
    }

    private static function nullableNonEmpty(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
