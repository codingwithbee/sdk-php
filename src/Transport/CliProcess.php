<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Transport;

use CodingWithBee\Bee\Exception\CliException;

/**
 * Runs `bee-gui` without a shell, streams stdout lines when requested and
 * applies a wall-clock timeout.
 *
 * @internal
 */
final class CliProcess
{
    /**
     * @param list<string> $command
     * @return array{stdout: string, stderr: string, exit_code: int}
     */
    public static function run(array $command, float $timeoutSeconds): array
    {
        return self::execute($command, $timeoutSeconds, null);
    }

    /**
     * @param list<string> $command
     * @param callable(string): void $onLine
     * @return array{stdout: string, stderr: string, exit_code: int}
     */
    public static function runStreaming(
        array $command,
        float $timeoutSeconds,
        callable $onLine,
    ): array {
        return self::execute($command, $timeoutSeconds, $onLine);
    }

    /**
     * @param list<string> $command
     * @param (callable(string): void)|null $onLine
     * @return array{stdout: string, stderr: string, exit_code: int}
     */
    private static function execute(
        array $command,
        float $timeoutSeconds,
        ?callable $onLine,
    ): array {
        if ($command === []) {
            throw new CliException('The bee-gui command is empty.', 1, 'invalid_command');
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $pipes = [];
        $process = @proc_open($command, $descriptors, $pipes);

        if (!is_resource($process)) {
            $error = error_get_last();
            $detail = is_array($error) && isset($error['message']) ? ': ' . $error['message'] : '';

            throw new CliException(
                'Could not start ' . $command[0] . $detail,
                1,
                'spawn_error',
                $command,
            );
        }

        if (isset($pipes[0])) {
            fclose($pipes[0]);
        }

        foreach ([1, 2] as $index) {
            if (isset($pipes[$index])) {
                stream_set_blocking($pipes[$index], false);
            }
        }

        $stdout = '';
        $stderr = '';
        $lineBuffer = '';
        $startedAt = microtime(true);
        $exitCode = null;
        $callbackError = null;

        try {
            while (true) {
                $status = proc_get_status($process);

                $read = [];

                foreach ([1, 2] as $index) {
                    if (isset($pipes[$index]) && !feof($pipes[$index])) {
                        $read[] = $pipes[$index];
                    }
                }

                if ($read !== []) {
                    $write = null;
                    $except = null;
                    $selected = @stream_select($read, $write, $except, 0, 100_000);

                    if ($selected !== false && $selected > 0) {
                        foreach ($read as $stream) {
                            $chunk = fread($stream, 65_536);

                            if ($chunk === false || $chunk === '') {
                                continue;
                            }

                            if ($stream === $pipes[1]) {
                                $stdout .= $chunk;

                                if ($onLine !== null) {
                                    $lineBuffer .= $chunk;

                                    while (($position = strpos($lineBuffer, "\n")) !== false) {
                                        $line = rtrim(substr($lineBuffer, 0, $position), "\r");
                                        $lineBuffer = substr($lineBuffer, $position + 1);

                                        if (trim($line) === '') {
                                            continue;
                                        }

                                        try {
                                            $onLine($line);
                                        } catch (\Throwable $exception) {
                                            $callbackError = $exception;
                                            break 2;
                                        }
                                    }
                                }
                            } else {
                                $stderr .= $chunk;
                            }
                        }
                    }
                } else {
                    usleep(10_000);
                }

                if (!$status['running']) {
                    $exitCode = (int) $status['exitcode'];
                    break;
                }

                if ($timeoutSeconds > 0 && microtime(true) - $startedAt > $timeoutSeconds) {
                    proc_terminate($process, 9);

                    throw new CliException(
                        sprintf(
                            'bee-gui did not finish within %.1f seconds.',
                            $timeoutSeconds,
                        ),
                        124,
                        'timeout',
                        $command,
                        $stderr,
                        $stdout,
                    );
                }
            }

            if ($callbackError !== null) {
                proc_terminate($process, 9);

                throw $callbackError;
            }

            // Drain anything left after the child exited.
            foreach ([1, 2] as $index) {
                if (!isset($pipes[$index])) {
                    continue;
                }

                $tail = stream_get_contents($pipes[$index]);

                if ($tail === false || $tail === '') {
                    continue;
                }

                if ($index === 1) {
                    $stdout .= $tail;

                    if ($onLine !== null) {
                        $lineBuffer .= $tail;
                    }
                } else {
                    $stderr .= $tail;
                }
            }

            if ($onLine !== null && trim($lineBuffer) !== '') {
                $onLine(rtrim($lineBuffer, "\r"));
            }
        } finally {
            foreach ([1, 2] as $index) {
                if (isset($pipes[$index]) && is_resource($pipes[$index])) {
                    fclose($pipes[$index]);
                }
            }

            if (is_resource($process)) {
                $closeCode = proc_close($process);

                if ($exitCode === null || $exitCode < 0) {
                    $exitCode = $closeCode;
                }
            }
        }

        return [
            'stdout' => $stdout,
            'stderr' => $stderr,
            'exit_code' => $exitCode ?? 1,
        ];
    }
}
