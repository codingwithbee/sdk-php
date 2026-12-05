<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Dto;

/**
 * Optional overrides for one prompt turn.
 *
 * In CLI mode images are forwarded as local paths (`--image`). Base64/data
 * images are written to a temporary file by the transport and cleaned up
 * afterwards. In API mode they are sent as `ImageInput` objects.
 */
final class MessageOptions
{
    /**
     * @param list<string|array<string, mixed>> $images
     */
    public function __construct(
        public readonly ?string $provider = null,
        public readonly ?string $model = null,
        public readonly bool $yes = false,
        public readonly array $images = [],
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function fromArray(array $options): self
    {
        $images = $options['images'] ?? [];

        if (!is_array($images)) {
            throw new \InvalidArgumentException('MessageOptions images must be an array.');
        }

        return new self(
            provider: self::nullableString($options['provider'] ?? null, 'provider'),
            model: self::nullableString($options['model'] ?? null, 'model'),
            yes: self::boolValue($options['yes'] ?? $options['auto_approve'] ?? false),
            images: array_values($images),
        );
    }

    public function withProvider(?string $provider): self
    {
        return new self($provider, $this->model, $this->yes, $this->images);
    }

    public function withModel(?string $model): self
    {
        return new self($this->provider, $model, $this->yes, $this->images);
    }

    public function withYes(bool $yes = true): self
    {
        return new self($this->provider, $this->model, $yes, $this->images);
    }

    public function withImage(string $path): self
    {
        return new self($this->provider, $this->model, $this->yes, [...$this->images, $path]);
    }

    /**
     * @param list<string|array<string, mixed>> $images
     */
    public function withImages(array $images): self
    {
        return new self($this->provider, $this->model, $this->yes, array_values($images));
    }

    /**
     * Payload fields merged into `POST /v1/chats/{id}/messages`.
     *
     * @return array<string, mixed>
     */
    public function toApiPayload(): array
    {
        $payload = [];

        if ($this->provider !== null && $this->provider !== '') {
            $payload['provider'] = $this->provider;
        }

        if ($this->model !== null && $this->model !== '') {
            $payload['model'] = $this->model;
        }

        if ($this->yes) {
            $payload['auto_approve'] = true;
        }

        if ($this->images !== []) {
            $payload['images'] = array_map(
                static fn (string|array $image): array => self::normalizeImage($image),
                $this->images,
            );
        }

        return $payload;
    }

    /**
     * Normalized image specs.
     *
     * @return list<array<string, string>>
     */
    public function imageSpecs(): array
    {
        return array_map(
            static fn (string|array $image): array => self::normalizeImage($image),
            $this->images,
        );
    }

    /**
     * @param string|array<string, mixed> $image
     * @return array<string, string>
     */
    private static function normalizeImage(string|array $image): array
    {
        if (is_string($image)) {
            if (trim($image) === '') {
                throw new \InvalidArgumentException('Image paths must not be empty.');
            }

            return ['path' => $image];
        }

        $provided = array_values(array_filter(
            ['path', 'data', 'base64'],
            static fn (string $key): bool => isset($image[$key]) && is_string($image[$key]) && $image[$key] !== '',
        ));

        if (count($provided) !== 1) {
            throw new \InvalidArgumentException(
                'Each image must provide exactly one of path, data or base64.',
            );
        }

        $normalized = [$provided[0] => (string) $image[$provided[0]]];

        foreach (['name', 'media_type'] as $key) {
            if (isset($image[$key]) && is_string($image[$key]) && $image[$key] !== '') {
                $normalized[$key] = $image[$key];
            }
        }

        return $normalized;
    }

    private static function nullableString(mixed $value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            throw new \InvalidArgumentException(sprintf('MessageOptions %s must be a string.', $field));
        }

        return $value;
    }

    private static function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value !== 0;
        }

        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
        }

        return false;
    }
}
