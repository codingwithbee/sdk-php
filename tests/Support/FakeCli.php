<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Tests\Support;

/**
 * Creates per-test scenarios for the fake `bee-cli` executable and exposes the
 * invocations it recorded.
 */
final class FakeCli
{
    private static ?string $directory = null;

    public static function reset(): void
    {
        $directory = self::directory();
        file_put_contents($directory . '/scenario.json', '{}');
        file_put_contents($directory . '/calls.ndjson', '');
        putenv('BEE_FAKE_CLI_SCENARIO=' . $directory . '/scenario.json');
        putenv('BEE_FAKE_CLI_LOG=' . $directory . '/calls.ndjson');
    }

    /**
     * @param array<string, mixed> $scenario
     */
    public static function scenario(array $scenario): void
    {
        self::reset();
        file_put_contents(
            self::directory() . '/scenario.json',
            json_encode($scenario, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );
    }

    public static function command(): string
    {
        $command = __DIR__ . '/fake-cli.php';

        if (!is_executable($command)) {
            @chmod($command, 0o755);
        }

        return $command;
    }

    /**
     * @return list<array{args: list<string>, cwd: string, time: float}>
     */
    public static function calls(): array
    {
        $path = self::directory() . '/calls.ndjson';

        if (!is_file($path)) {
            return [];
        }

        $calls = [];

        foreach (preg_split('/\r\n|\r|\n/', (string) file_get_contents($path)) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $decoded = json_decode($line, true);

            if (is_array($decoded)) {
                $calls[] = $decoded;
            }
        }

        return $calls;
    }

    /**
     * @return list<string>
     */
    public static function lastArgs(): array
    {
        $calls = self::calls();

        if ($calls === []) {
            return [];
        }

        return $calls[count($calls) - 1]['args'];
    }

    private static function directory(): string
    {
        if (self::$directory !== null) {
            return self::$directory;
        }

        $directory = dirname(__DIR__) . '/.tmp';

        if (!is_dir($directory) && !mkdir($directory, 0o777, true) && !is_dir($directory)) {
            throw new \RuntimeException('Could not create the test temporary directory.');
        }

        return self::$directory = $directory;
    }
}
