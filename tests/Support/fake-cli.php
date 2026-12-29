#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Fake `bee-cli` used by the PHPUnit suite.
 *
 * The scenario file is selected with BEE_FAKE_CLI_SCENARIO. It maps an
 * operation name (version, list-tools, ...) to:
 *   stdout, stderr, exit, delay_ms, stdout_lines (list of lines).
 *
 * Every invocation is appended as JSON to BEE_FAKE_CLI_LOG.
 */

$args = array_slice($argv, 1);

$images = [];
foreach ($args as $index => $arg) {
    if ($arg !== '--image' || !isset($args[$index + 1])) {
        continue;
    }

    $imagePath = $args[$index + 1];
    $images[] = [
        'path' => $imagePath,
        'exists' => is_file($imagePath),
        'size' => is_file($imagePath) ? (int) filesize($imagePath) : 0,
    ];
}

$log = getenv('BEE_FAKE_CLI_LOG');
if (is_string($log) && $log !== '') {
    file_put_contents(
        $log,
        json_encode([
            'args' => $args,
            'images' => $images,
            'cwd' => getcwd(),
            'time' => microtime(true),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL,
        FILE_APPEND | LOCK_EX,
    );
}

$scenarioPath = getenv('BEE_FAKE_CLI_SCENARIO');
$scenario = [];
if (is_string($scenarioPath) && $scenarioPath !== '' && is_file($scenarioPath)) {
    $decoded = json_decode((string) file_get_contents($scenarioPath), true);
    if (is_array($decoded)) {
        $scenario = $decoded;
    }
}

$operations = [
    '--version' => 'version',
    '--list-tools' => 'list-tools',
    '--list-workspaces' => 'list-workspaces',
    '--create-workspace' => 'create-workspace',
    '--delete-workspace' => 'delete-workspace',
    '--list-chats' => 'list-chats',
    '--create-chat' => 'create-chat',
    '--show-chat' => 'get-chat',
    '--delete-chat' => 'delete-chat',
    '--import-conversation' => 'import-conversation',
    '--usage' => 'usage',
    '--set-compaction-model' => 'set-compaction-model',
    '--reset-compaction-model' => 'reset-compaction-model',
    '--list-prompts' => 'list-prompts',
    '--get-prompt' => 'get-prompt',
    '--create-prompt' => 'create-prompt',
    '--update-prompt' => 'update-prompt',
    '--delete-prompt' => 'delete-prompt',
    '--prompt' => 'prompt',
    '--check-update' => 'check-update',
    '--update' => 'update',
];

$operation = 'default';
foreach ($operations as $flag => $name) {
    if (in_array($flag, $args, true)) {
        $operation = $name;
        break;
    }
}

$response = $scenario[$operation] ?? $scenario['default'] ?? [];
$delayMs = (int) ($response['delay_ms'] ?? 0);

if ($delayMs > 0) {
    usleep($delayMs * 1000);
}

$stdout = $response['stdout'] ?? null;
$lines = $response['stdout_lines'] ?? null;

if (is_array($lines)) {
    foreach ($lines as $line) {
        fwrite(STDOUT, (string) $line . PHP_EOL);
        fflush(STDOUT);

        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }
    }
} elseif (is_string($stdout)) {
    fwrite(STDOUT, $stdout);
    fflush(STDOUT);
}

if (isset($response['stderr']) && is_string($response['stderr'])) {
    fwrite(STDERR, $response['stderr']);
    fflush(STDERR);
}

exit((int) ($response['exit'] ?? 0));
