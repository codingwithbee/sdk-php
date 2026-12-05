<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

use CodingWithBee\Bee\Internal\Arr;

/**
 * One progress step emitted while an update is downloaded or installed.
 */
final class UpdateProgress
{
    public function __construct(
        public readonly string $phase,
        public readonly int $received,
        public readonly ?int $total = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $phase = Arr::string($data, 'phase', 'downloading');

        if (isset($data['type']) && is_string($data['type'])
            && in_array($data['type'], ['downloading', 'installing'], true)) {
            $phase = $data['type'];
        }

        return new self(
            phase: $phase,
            received: Arr::int(
                $data,
                'received',
                Arr::int($data, 'downloaded', Arr::int($data, 'bytes_received', 0)),
            ),
            total: Arr::nullableInt(
                $data,
                'total',
            ) ?? Arr::nullableInt($data, 'total_bytes'),
        );
    }

    public function isDownloading(): bool
    {
        return $this->phase === 'downloading';
    }

    public function isInstalling(): bool
    {
        return $this->phase === 'installing';
    }

    public function isComplete(): bool
    {
        return $this->total !== null && $this->total > 0 && $this->received >= $this->total;
    }

    public function percent(): ?float
    {
        if ($this->total === null || $this->total <= 0) {
            return null;
        }

        return min(100.0, max(0.0, ($this->received / $this->total) * 100.0));
    }
}
