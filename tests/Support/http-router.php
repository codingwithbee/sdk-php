<?php

declare(strict_types=1);

/**
 * Router for the PHP built-in server used by the SDK tests.
 */

function test_log(string $line): void
{
    $log = getenv('BEE_TEST_HTTP_LOG');

    if (is_string($log) && $log !== '') {
        file_put_contents($log, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}

function test_scenario(): array
{
    $path = getenv('BEE_TEST_HTTP_SCENARIO');

    if (!is_string($path) || $path === '' || !is_file($path)) {
        return [];
    }

    $decoded = json_decode((string) file_get_contents($path), true);

    return is_array($decoded) ? $decoded : [];
}

function test_respond(int $status, mixed $payload, array $headers = []): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    foreach ($headers as $name => $value) {
        header($name . ': ' . $value);
    }

    if ($payload !== null) {
        echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    exit;
}

function test_fail(int $status, string $code, string $message, mixed $details = null): never
{
    $body = ['code' => $code, 'message' => $message];

    if ($details !== null) {
        $body['details'] = $details;
    }

    test_respond($status, $body);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?: '/';
$query = [];
parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
$rawBody = file_get_contents('php://input');
$body = null;

if (is_string($rawBody) && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    $body = is_array($decoded) ? $decoded : null;
}

test_log((string) json_encode([
    'method' => $method,
    'uri' => $uri,
    'path' => $path,
    'query' => $query,
    'body' => $body,
    'headers' => function_exists('getallheaders') ? getallheaders() : [],
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

$scenario = test_scenario();
$overrideKey = $method . ' ' . $path;

if (isset($scenario['overrides'][$overrideKey]) && is_array($scenario['overrides'][$overrideKey])) {
    $override = $scenario['overrides'][$overrideKey];
    $status = (int) ($override['status'] ?? 200);

    if (array_key_exists('raw', $override)) {
        http_response_code($status);
        header('Content-Type: ' . ($override['content_type'] ?? 'text/plain'));
        echo (string) $override['raw'];
        exit;
    }

    test_respond($status, $override['body'] ?? null, is_array($override['headers'] ?? null) ? $override['headers'] : []);
}

if ($method === 'GET' && $path === '/v1/version') {
    test_respond(200, $scenario['version'] ?? [
        'api_version' => '0.1.0',
        'agent_version' => '0.2.0',
        'api_path_version' => 'v1',
        'supported_api_versions' => ['v1'],
    ]);
}

if ($method === 'GET' && $path === '/v1/tools') {
    test_respond(200, $scenario['tools'] ?? ['tools' => ['read_file', 'write_file']]);
}

if ($method === 'GET' && $path === '/v1/workspaces') {
    test_respond(200, $scenario['workspaces'] ?? [
        'workspaces' => [[
            'id' => 'ws_1',
            'name' => 'demo',
            'directories' => ['/tmp/demo'],
        ]],
    ]);
}

if ($method === 'POST' && $path === '/v1/workspaces') {
    $name = is_array($body) ? (string) ($body['name'] ?? '') : '';
    $pathValue = is_array($body) ? (string) ($body['path'] ?? '') : '';
    $directories = is_array($body) && is_array($body['directories'] ?? null)
        ? array_values($body['directories'])
        : [];
    $allDirectories = $pathValue === '' ? $directories : [$pathValue, ...$directories];

    test_respond(201, $scenario['create_workspace'] ?? [
        'id' => 'ws_new',
        'name' => $name,
        'directories' => $allDirectories,
    ]);
}

if ($method === 'DELETE' && preg_match('#^/v1/workspaces/([^/]+)$#', $path, $matches) === 1) {
    test_respond(204, null);
}

if ($method === 'GET' && $path === '/v1/chats') {
    $workspaceId = isset($query['workspace']) ? (string) $query['workspace'] : '';
    $chats = $scenario['list_chats'] ?? [
        'workspace_id' => $workspaceId,
        'chats' => [[
            'id' => 'chat_1',
            'workspace_id' => $workspaceId,
            'title' => 'First chat',
        ]],
    ];

    test_respond(200, $chats);
}

if ($method === 'POST' && $path === '/v1/chats') {
    $workspaceId = is_array($body) ? (string) ($body['workspace'] ?? '') : '';
    $title = is_array($body) && isset($body['title']) ? (string) $body['title'] : '';

    test_respond(201, $scenario['create_chat'] ?? [
        'id' => 'chat_new',
        'workspace_id' => $workspaceId,
        'title' => $title,
    ]);
}

if (preg_match('#^/v1/chats/([^/]+)$#', $path, $matches) === 1) {
    $chatId = rawurldecode($matches[1]);

    if ($method === 'GET') {
        test_respond(200, $scenario['get_chat'] ?? [
            'id' => $chatId,
            'workspace_id' => 'ws_1',
            'title' => 'First chat',
        ]);
    }

    if ($method === 'DELETE') {
        test_respond(204, null);
    }
}

if ($method === 'GET' && $path === '/v1/usage') {
    test_respond(200, $scenario['usage'] ?? [
        'tokens' => 150,
        'cost' => 0.01,
        'input_tokens' => 100,
        'output_tokens' => 50,
        'cached_input_tokens' => 2,
        'models' => ['fake/fake-model'],
        'days' => [[
            'date' => '2026-12-18',
            'tokens' => 150,
            'cost' => 0.01,
            'input_tokens' => 100,
            'output_tokens' => 50,
            'cached_input_tokens' => 2,
            'models' => [
                'fake/fake-model' => [
                    'tokens' => 150,
                    'cost' => 0.01,
                    'input_tokens' => 100,
                    'output_tokens' => 50,
                    'cached_input_tokens' => 2,
                ],
            ],
        ]],
    ]);
}

if ($method === 'PUT' && $path === '/v1/settings/compaction-model') {
    $provider = is_array($body) ? (string) ($body['provider'] ?? '') : '';
    $model = is_array($body) ? (string) ($body['model'] ?? '') : '';

    test_respond(200, $scenario['compaction_model'] ?? [
        'compaction_provider' => $provider,
        'compaction_model' => $model,
    ]);
}

if ($method === 'DELETE' && $path === '/v1/settings/compaction-model') {
    test_respond(200, $scenario['compaction_model_reset'] ?? [
        'compaction_provider' => '',
        'compaction_model' => '',
    ]);
}

if ($method === 'GET' && $path === '/v1/prompts') {
    test_respond(200, $scenario['list_prompts'] ?? [
        'prompts' => [
            [
                'key' => 'system',
                'label' => 'System prompt',
                'is_protected' => true,
                'builtin' => true,
                'updated_at' => '2026-12-18T00:00:00.000Z',
            ],
            [
                'key' => 'reviewer',
                'label' => 'Reviewer',
                'is_protected' => false,
                'builtin' => false,
                'updated_at' => '2026-12-18T00:00:00.000Z',
            ],
        ],
    ]);
}

if ($method === 'POST' && $path === '/v1/prompts') {
    $key = is_array($body) ? (string) ($body['key'] ?? '') : '';
    $promptText = is_array($body) ? (string) ($body['prompt'] ?? '') : '';
    $label = is_array($body) && array_key_exists('label', $body)
        ? (string) $body['label']
        : '';

    test_respond(201, $scenario['create_prompt'] ?? [
        'key' => $key,
        'label' => $label,
        'prompt' => $promptText,
        'is_protected' => false,
        'builtin' => false,
        'updated_at' => '2026-12-18T00:00:00.000Z',
    ]);
}

if (preg_match('#^/v1/prompts/([^/]+)$#', $path, $matches) === 1) {
    $key = rawurldecode($matches[1]);

    if ($method === 'GET') {
        test_respond(200, $scenario['get_prompt'] ?? [
            'key' => $key,
            'label' => 'Prompt ' . $key,
            'prompt' => 'Body of ' . $key,
            'is_protected' => false,
            'builtin' => false,
            'updated_at' => '2026-12-18T00:00:00.000Z',
        ]);
    }

    if ($method === 'PUT') {
        $promptText = is_array($body) ? (string) ($body['prompt'] ?? '') : '';
        $label = is_array($body) && array_key_exists('label', $body)
            ? (string) $body['label']
            : '';

        test_respond(200, $scenario['update_prompt'] ?? [
            'key' => $key,
            'label' => $label,
            'prompt' => $promptText,
            'is_protected' => false,
            'builtin' => false,
            'updated_at' => '2026-12-18T00:00:00.000Z',
        ]);
    }

    if ($method === 'DELETE') {
        test_respond(204, null);
    }
}

if ($method === 'POST' && preg_match('#^/v1/chats/([^/]+)/import$#', $path, $matches) === 1) {
    $chatId = rawurldecode($matches[1]);
    test_respond(200, $scenario['import_conversation'] ?? [
        'chat_id' => $chatId,
        'format' => is_array($body) ? (string) ($body['format'] ?? 'auto') : 'auto',
        'imported' => 2,
        'skipped' => 0,
    ]);
}

if ($method === 'POST' && preg_match('#^/v1/chats/([^/]+)/messages$#', $path, $matches) === 1) {
    $chatId = rawurldecode($matches[1]);

    test_respond(200, $scenario['send_message'] ?? [
        'chat' => $chatId,
        'provider' => 'deepseek',
        'model' => 'deepseek-chat',
        'ok' => true,
        'cancelled' => false,
        'text' => 'Hello from Bee',
        'error' => '',
        'image_count' => 0,
        'usage' => [
            'input_tokens' => 10,
            'output_tokens' => 5,
            'cached_input_tokens' => 0,
            'cost_usd' => 0.001,
            'cost_known' => true,
            'cost_estimated' => false,
        ],
        'cost' => ['usd' => 0.001, 'known' => true, 'estimated' => false],
    ]);
}

if ($method === 'POST' && preg_match('#^/v1/chats/([^/]+)/messages/stream$#', $path, $matches) === 1) {
    $chatId = rawurldecode($matches[1]);
    $events = $scenario['stream'] ?? [
        [
            'protocol' => 'bee.stream',
            'version' => 1,
            'type' => 'message_delta',
            'sequence' => 0,
            'conversation' => $chatId,
            'workspace' => 'demo',
            'timestamp' => '2026-12-05T00:00:00.000Z',
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'kind' => 'assistant',
            'role' => 'assistant',
            'is_tool' => false,
            'text' => 'Hel',
        ],
        [
            'protocol' => 'bee.stream',
            'version' => 1,
            'type' => 'message_delta',
            'sequence' => 1,
            'conversation' => $chatId,
            'workspace' => 'demo',
            'timestamp' => '2026-12-05T00:00:00.100Z',
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'kind' => 'assistant',
            'role' => 'assistant',
            'is_tool' => false,
            'text' => 'lo',
        ],
        [
            'protocol' => 'bee.stream',
            'version' => 1,
            'type' => 'done',
            'sequence' => 2,
            'conversation' => $chatId,
            'workspace' => 'demo',
            'timestamp' => '2026-12-05T00:00:00.200Z',
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'kind' => 'done',
            'is_tool' => false,
            'ok' => true,
            'cancelled' => false,
        ],
    ];

    if (is_string($events)) {
        $events = json_decode($events, true) ?: [];
    }

    http_response_code(200);
    header('Content-Type: application/x-ndjson; charset=utf-8');

    foreach ($events as $event) {
        echo json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
        @ob_flush();
        flush();

        if (isset($scenario['stream_delay_ms'])) {
            usleep((int) $scenario['stream_delay_ms'] * 1000);
        }
    }

    exit;
}

if ($method === 'GET' && $path === '/v1/update') {
    test_respond(200, $scenario['update_info'] ?? [
        'available' => true,
        'frontend' => 'bee-api',
        'name' => 'API',
        'current_version' => '0.1.0',
        'latest_version' => '0.2.0',
        'current_agent_version' => '0.2.0',
        'latest_agent_version' => '0.2.0',
        'download_url' => 'https://codewithbee.com/dist/linux/API/bee-api',
    ]);
}

if ($method === 'POST' && $path === '/v1/update') {
    test_respond(200, $scenario['update_result'] ?? [
        'updated' => true,
        'restart_required' => true,
        'version' => '0.2.0',
        'message' => 'Restart the API.',
        'progress' => [
            ['phase' => 'downloading', 'received' => 50, 'total' => 100],
            ['phase' => 'installing', 'received' => 100, 'total' => 100],
        ],
    ]);
}

test_fail(404, 'not_found', 'No such route: ' . $method . ' ' . $path);
