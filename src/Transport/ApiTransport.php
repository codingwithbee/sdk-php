<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Transport;

use CodingWithBee\Bee\Dto\Chat;
use CodingWithBee\Bee\Dto\CompactionModel;
use CodingWithBee\Bee\Dto\ConversationImportResult;
use CodingWithBee\Bee\Dto\MessageOptions;
use CodingWithBee\Bee\Dto\MessageResult;
use CodingWithBee\Bee\Dto\Prompt;
use CodingWithBee\Bee\Dto\PromptSummary;
use CodingWithBee\Bee\Dto\StreamEvent;
use CodingWithBee\Bee\Dto\UpdateInfo;
use CodingWithBee\Bee\Dto\UpdateProgress;
use CodingWithBee\Bee\Dto\UpdateResult;
use CodingWithBee\Bee\Dto\UsageSummary;
use CodingWithBee\Bee\Dto\VersionInfo;
use CodingWithBee\Bee\Dto\Workspace;
use CodingWithBee\Bee\Exception\ApiException;
use CodingWithBee\Bee\Internal\Arr;
use CodingWithBee\Bee\Internal\Json;

/**
 * Backend implemented with the Bee REST API (`/v1`).
 */
final class ApiTransport implements Transport
{
    private readonly string $apiBaseUrl;

    public function __construct(
        string $baseUrl = 'http://127.0.0.1:8787',
        private readonly float $timeoutSeconds = 30.0,
    ) {
        $baseUrl = rtrim(trim($baseUrl), '/');

        if ($baseUrl === '' || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            throw new \InvalidArgumentException('The API base URL must be a valid HTTP(S) URL.');
        }

        if (!preg_match('#^https?://#i', $baseUrl)) {
            throw new \InvalidArgumentException('The API base URL must use http or https.');
        }

        $this->apiBaseUrl = str_ends_with($baseUrl, '/v1') ? $baseUrl : $baseUrl . '/v1';
    }

    public function backend(): string
    {
        return 'api';
    }

    public function version(): VersionInfo
    {
        return VersionInfo::fromApi($this->request('GET', '/version'));
    }

    public function listTools(): array
    {
        $payload = $this->request('GET', '/tools');

        if (!array_key_exists('tools', $payload)) {
            throw new ApiException(
                'The Bee API response does not contain a tools list.',
                200,
                'invalid_response',
                null,
                Json::encode($payload),
            );
        }

        return Arr::strings($payload, 'tools');
    }

    public function listWorkspaces(): array
    {
        $payload = $this->request('GET', '/workspaces');

        if (!array_key_exists('workspaces', $payload)) {
            throw new ApiException(
                'The Bee API response does not contain a workspaces list.',
                200,
                'invalid_response',
                null,
                Json::encode($payload),
            );
        }

        return array_map(
            static fn (array $item): Workspace => Workspace::fromApi($item),
            Arr::objects($payload, 'workspaces'),
        );
    }

    public function createWorkspace(string $name, array $directories): Workspace
    {
        $name = trim($name);

        if ($name === '') {
            throw new \InvalidArgumentException('The workspace name must not be empty.');
        }

        $directories = array_values(array_map(
            static fn (mixed $directory): string => is_string($directory) ? trim($directory) : '',
            $directories,
        ));

        if ($directories === [] || in_array('', $directories, true)) {
            throw new \InvalidArgumentException(
                'createWorkspace() requires at least one non-empty directory.',
            );
        }

        $workspace = Workspace::fromApi($this->request('POST', '/workspaces', [
            'name' => $name,
            'path' => $directories[0],
            'directories' => array_slice($directories, 1),
        ]));

        return new Workspace(
            id: $workspace->id !== '' ? $workspace->id : $name,
            name: $workspace->name !== '' ? $workspace->name : $name,
            directories: $workspace->directories !== [] ? $workspace->directories : $directories,
        );
    }

    public function deleteWorkspace(string $idOrName): void
    {
        $idOrName = trim($idOrName);

        if ($idOrName === '') {
            throw new \InvalidArgumentException('The workspace id or name must not be empty.');
        }

        $this->request('DELETE', '/workspaces/' . rawurlencode($idOrName));
    }

    public function listChats(string $workspace): array
    {
        $workspace = trim($workspace);

        if ($workspace === '') {
            throw new \InvalidArgumentException('The workspace must not be empty.');
        }

        $payload = $this->request(
            'GET',
            '/chats?' . http_build_query(['workspace' => $workspace]),
        );

        if (!array_key_exists('chats', $payload)) {
            throw new ApiException(
                'The Bee API response does not contain a chats list.',
                200,
                'invalid_response',
                null,
                Json::encode($payload),
            );
        }

        $fallback = Arr::string($payload, 'workspace_id', $workspace);

        return array_map(
            static fn (array $item): Chat => Chat::fromApi($item, $fallback),
            Arr::objects($payload, 'chats'),
        );
    }

    public function createChat(string $workspace, string $title = ''): Chat
    {
        $workspace = trim($workspace);

        if ($workspace === '') {
            throw new \InvalidArgumentException('The workspace must not be empty.');
        }

        $body = ['workspace' => $workspace];

        if ($title !== '') {
            $body['title'] = $title;
        }

        return Chat::fromApi($this->request('POST', '/chats', $body), $workspace);
    }

    public function getChat(string $chatId): Chat
    {
        $chatId = trim($chatId);

        if ($chatId === '') {
            throw new \InvalidArgumentException('The chat id must not be empty.');
        }

        return Chat::fromApi($this->request('GET', '/chats/' . rawurlencode($chatId)));
    }

    public function deleteChat(string $chatId): void
    {
        $chatId = trim($chatId);

        if ($chatId === '') {
            throw new \InvalidArgumentException('The chat id must not be empty.');
        }

        $this->request('DELETE', '/chats/' . rawurlencode($chatId));
    }

    public function sendMessage(
        string $chatId,
        string $prompt,
        ?MessageOptions $options = null,
    ): MessageResult {
        $options ??= new MessageOptions();
        $body = array_merge(['text' => $prompt], $options->toApiPayload());

        $payload = $this->request(
            'POST',
            '/chats/' . rawurlencode($chatId) . '/messages',
            $body,
        );

        return MessageResult::fromApi($payload, $chatId);
    }

    public function streamMessage(
        string $chatId,
        string $prompt,
        callable $onEvent,
        ?MessageOptions $options = null,
    ): void {
        $options ??= new MessageOptions();
        $body = array_merge(['text' => $prompt], $options->toApiPayload());
        $errorMessage = null;
        $done = null;

        $this->stream(
            '/chats/' . rawurlencode($chatId) . '/messages/stream',
            $body,
            function (StreamEvent $event) use ($onEvent, &$errorMessage, &$done): void {
                $onEvent($event);

                if ($event->isError()) {
                    $errorMessage = $event->message() ?? 'The API reported a stream error.';
                }

                if ($event->isDone()) {
                    $done = $event;
                }
            },
        );

        if ($errorMessage !== null) {
            throw new ApiException($errorMessage, 200, 'stream_error');
        }

        if (!$done instanceof StreamEvent) {
            throw new ApiException(
                'The API stream ended without a done event.',
                200,
                'incomplete_stream',
            );
        }

        if (!Arr::bool($done->data, 'ok', true) && !Arr::bool($done->data, 'cancelled')) {
            throw new ApiException(
                Arr::string($done->data, 'error', 'The run failed.'),
                200,
                'run_failed',
            );
        }
    }

    public function importConversation(
        string $chatId,
        string $content,
        string $format = 'auto',
    ): ConversationImportResult {
        $chatId = trim($chatId);

        if ($chatId === '') {
            throw new \InvalidArgumentException('The chat id must not be empty.');
        }

        $payload = $this->request(
            'POST',
            '/chats/' . rawurlencode($chatId) . '/import',
            [
                'content_base64' => base64_encode($content),
                'format' => trim($format) !== '' ? trim($format) : 'auto',
            ],
        );

        return ConversationImportResult::fromArray($payload, $chatId);
    }

    public function usage(): UsageSummary
    {
        return UsageSummary::fromArray($this->request('GET', '/usage'));
    }

    public function setCompactionModel(string $provider, string $model): CompactionModel
    {
        $provider = trim($provider);
        $model = trim($model);

        if ($provider === '' || $model === '') {
            throw new \InvalidArgumentException(
                'setCompactionModel() requires a provider and model.',
            );
        }

        $payload = $this->request('PUT', '/settings/compaction-model', [
            'provider' => $provider,
            'model' => $model,
        ]);

        return CompactionModel::fromArray($payload, $provider, $model);
    }

    public function resetCompactionModel(): CompactionModel
    {
        return CompactionModel::fromArray(
            $this->request('DELETE', '/settings/compaction-model'),
        );
    }

    public function listPrompts(): array
    {
        $payload = $this->request('GET', '/prompts');

        if (!array_key_exists('prompts', $payload)) {
            throw new ApiException(
                'The Bee API response does not contain a prompts list.',
                200,
                'invalid_response',
                null,
                Json::encode($payload),
            );
        }

        return array_map(
            static fn (array $item): PromptSummary => PromptSummary::fromArray($item),
            Arr::objects($payload, 'prompts'),
        );
    }

    public function getPrompt(string $key): Prompt
    {
        $key = $this->promptKey($key);

        return Prompt::fromArray(
            $this->request('GET', '/prompts/' . rawurlencode($key)),
        );
    }

    public function createPrompt(string $key, string $prompt, string $label = ''): Prompt
    {
        $key = $this->promptKey($key);
        $body = ['key' => $key, 'prompt' => $prompt];

        if ($label !== '') {
            $body['label'] = $label;
        }

        return Prompt::fromArray($this->request('POST', '/prompts', $body));
    }

    public function updatePrompt(string $key, string $prompt, string $label = ''): Prompt
    {
        $key = $this->promptKey($key);
        $body = ['prompt' => $prompt];

        if ($label !== '') {
            $body['label'] = $label;
        }

        return Prompt::fromArray(
            $this->request('PUT', '/prompts/' . rawurlencode($key), $body),
        );
    }

    public function deletePrompt(string $key): void
    {
        $key = $this->promptKey($key);

        $this->request('DELETE', '/prompts/' . rawurlencode($key));
    }

    public function checkUpdate(): UpdateInfo
    {
        $info = UpdateInfo::fromArray($this->request('GET', '/update'), 'bee-api');

        if ($info->currentVersion === '' || $info->currentAgentVersion === '') {
            $version = $this->version();
            $info = $info->withCurrent($version->version, $version->agentVersion);
        }

        return $info;
    }

    public function update(?callable $onProgress = null): UpdateResult
    {
        $payload = $this->request('POST', '/update');

        foreach (Arr::objects($payload, 'progress') as $progress) {
            if ($onProgress !== null) {
                $onProgress(UpdateProgress::fromArray($progress));
            }
        }

        return UpdateResult::fromArray($payload);
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $url = $this->apiBaseUrl . $path;
        $handle = curl_init($url);

        if ($handle === false) {
            throw new ApiException('Could not initialize the HTTP client.', 0, 'network_error');
        }

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'User-Agent: codingwithbee-bee-sdk/1.0',
        ];

        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => max(1, (int) min(10, $this->timeoutSeconds)),
            CURLOPT_TIMEOUT => max(1, (int) $this->timeoutSeconds),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, Json::encode($body));
        }

        $raw = curl_exec($handle);

        if ($raw === false) {
            $error = curl_error($handle);
            $errno = curl_errno($handle);

            throw new ApiException(
                sprintf('Could not reach the Bee API at %s: %s', $url, $error !== '' ? $error : 'unknown error'),
                0,
                $errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'network_error',
            );
        }

        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        if ($status < 200 || $status >= 300) {
            throw ApiException::fromResponse($status, $raw);
        }

        if (trim($raw) === '') {
            return [];
        }

        $payload = Json::tryObject($raw);

        if ($payload === null) {
            throw new ApiException(
                'The Bee API returned a response that is not valid JSON.',
                $status,
                'invalid_response',
                null,
                $raw,
            );
        }

        return $payload;
    }

    private function promptKey(string $key): string
    {
        if (trim($key) === '') {
            throw new \InvalidArgumentException('The prompt key must not be empty.');
        }

        return $key;
    }

    /**
     * Read an NDJSON response and emit one StreamEvent per line.
     *
     * @param array<string, mixed> $body
     * @param callable(StreamEvent): void $onEvent
     */
    private function stream(string $path, array $body, callable $onEvent): void
    {
        $url = $this->apiBaseUrl . $path;
        $handle = curl_init($url);

        if ($handle === false) {
            throw new ApiException('Could not initialize the HTTP client.', 0, 'network_error');
        }

        $status = 0;
        $buffer = '';
        $errorBody = '';
        $callbackError = null;

        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => Json::encode($body),
            CURLOPT_CONNECTTIMEOUT => max(1, (int) min(10, $this->timeoutSeconds)),
            CURLOPT_TIMEOUT => 1800,
            CURLOPT_HTTPHEADER => [
                'Accept: application/x-ndjson',
                'Content-Type: application/json',
                'User-Agent: codingwithbee-bee-sdk/1.0',
            ],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$status): int {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $header, $matches) === 1) {
                    $status = (int) $matches[1];
                }

                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (
                &$buffer,
                &$errorBody,
                &$status,
                &$callbackError,
                $onEvent,
            ): int {
                $length = strlen($chunk);

                if ($callbackError !== null) {
                    return 0;
                }

                if ($status >= 400) {
                    $errorBody .= $chunk;

                    return $length;
                }

                $buffer .= $chunk;

                while (($position = strpos($buffer, "\n")) !== false) {
                    $line = rtrim(substr($buffer, 0, $position), "\r");
                    $buffer = substr($buffer, $position + 1);

                    if (trim($line) === '') {
                        continue;
                    }

                    $payload = Json::tryObject($line);

                    if ($payload === null) {
                        $callbackError = new ApiException(
                            'The Bee API stream contained a line that is not valid JSON.',
                            200,
                            'invalid_stream',
                            null,
                            $line,
                        );

                        return 0;
                    }

                    try {
                        $onEvent(StreamEvent::fromArray($payload));
                    } catch (\Throwable $exception) {
                        $callbackError = $exception;

                        return 0;
                    }
                }

                return $length;
            },
        ]);

        $executed = curl_exec($handle);
        $errno = curl_errno($handle);
        $error = curl_error($handle);

        if ($callbackError !== null) {
            throw $callbackError;
        }

        if ($executed === false) {
            throw new ApiException(
                sprintf('The Bee API stream failed: %s', $error !== '' ? $error : 'unknown error'),
                0,
                $errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'network_error',
            );
        }

        if ($status < 200 || $status >= 300) {
            throw ApiException::fromResponse($status, $errorBody);
        }

        if (trim($buffer) !== '') {
            $payload = Json::tryObject($buffer);

            if ($payload === null) {
                throw new ApiException(
                    'The Bee API stream ended with an incomplete JSON line.',
                    $status,
                    'invalid_stream',
                    null,
                    $buffer,
                );
            }

            $onEvent(StreamEvent::fromArray($payload));
        }
    }
}
