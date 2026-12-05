<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Exception;

/**
 * A failure while running the `bee-gui` command.
 */
final class CliException extends BeeException
{
    public readonly int $exitCode;

    /**
     * @var list<string>
     */
    public readonly array $command;

    public readonly string $stderr;

    public readonly ?string $stdout;

    /**
     * @param list<string> $command
     */
    public function __construct(
        string $message,
        int $exitCode,
        string $errorCode = 'cli_error',
        array $command = [],
        string $stderr = '',
        ?string $stdout = null,
        ?\Throwable $previous = null,
    ) {
        $this->exitCode = $exitCode;
        $this->command = $command;
        $this->stderr = $stderr;
        $this->stdout = $stdout;

        parent::__construct($message, $exitCode, $errorCode, null, $previous);
    }

    /**
     * @return list<string>
     */
    public function command(): array
    {
        return $this->command;
    }

    public function exitCode(): int
    {
        return $this->status();
    }

    public function stderr(): string
    {
        return $this->stderr;
    }

    public function stdout(): ?string
    {
        return $this->stdout;
    }

    public function commandLine(): string
    {
        return implode(' ', array_map(
            static fn (string $part): string => str_contains($part, ' ')
                ? '"' . addcslashes($part, '"\\') . '"'
                : $part,
            $this->command,
        ));
    }
}
