<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Tests\Support;

/**
 * Starts the PHP built-in server used as the fake Bee API and keeps its
 * scenario/request log isolated per test.
 */
final class TestServer
{
    private static mixed $process = null;
    private static ?int $port = null;
    private static ?string $directory = null;

    public static function start(): void
    {
        $directory = self::directory();
        file_put_contents($directory . '/scenario.json', '{}');
        file_put_contents($directory . '/requests.ndjson', '');
        file_put_contents($directory . '/server.out', '');
        file_put_contents($directory . '/server.err', '');

        putenv('BEE_TEST_HTTP_SCENARIO=' . $directory . '/scenario.json');
        putenv('BEE_TEST_HTTP_LOG=' . $directory . '/requests.ndjson');

        $port = self::freePort();
        $command = [
            PHP_BINARY,
            '-S',
            '127.0.0.1:' . $port,
            __DIR__ . '/http-router.php',
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $directory . '/server.out', 'a'],
            2 => ['file', $directory . '/server.err', 'a'],
        ];

        $pipes = [];
        $process = proc_open($command, $descriptors, $pipes);

        if (!is_resource($process)) {
            throw new \RuntimeException('Could not start the fake Bee API server.');
        }

        if (isset($pipes[0])) {
            fclose($pipes[0]);
        }

        self::$process = $process;
        self::$port = $port;

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $socket = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.1);

            if (is_resource($socket)) {
                fclose($socket);

                return;
            }

            usleep(50_000);
        }

        self::stop();

        throw new \RuntimeException(sprintf(
            'The fake Bee API server did not start on port %d: %s',
            $port,
            (string) file_get_contents($directory . '/server.err'),
        ));
    }

    public static function stop(): void
    {
        if (is_resource(self::$process)) {
            proc_terminate(self::$process, 9);
            proc_close(self::$process);
        }

        self::$process = null;
    }

    public static function baseUrl(): string
    {
        if (self::$port === null) {
            throw new \LogicException('The fake Bee API server has not been started.');
        }

        return 'http://127.0.0.1:' . self::$port;
    }

    public static function reset(): void
    {
        file_put_contents(self::directory() . '/scenario.json', '{}');
        file_put_contents(self::directory() . '/requests.ndjson', '');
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

    /**
     * @return list<array<string, mixed>>
     */
    public static function requests(): array
    {
        $path = self::directory() . '/requests.ndjson';

        if (!is_file($path)) {
            return [];
        }

        $requests = [];

        foreach (preg_split('/\r\n|\r|\n/', (string) file_get_contents($path)) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $decoded = json_decode($line, true);

            if (is_array($decoded)) {
                $requests[] = $decoded;
            }
        }

        return $requests;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function lastRequest(): ?array
    {
        $requests = self::requests();

        return $requests === [] ? null : $requests[count($requests) - 1];
    }

    public static function directory(): string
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

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);

        if ($socket === false) {
            throw new \RuntimeException('Could not reserve a test port: ' . $errorMessage);
        }

        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        if (!is_string($name) || !str_contains($name, ':')) {
            throw new \RuntimeException('Could not determine the test port.');
        }

        return (int) substr($name, strrpos($name, ':') + 1);
    }
}
