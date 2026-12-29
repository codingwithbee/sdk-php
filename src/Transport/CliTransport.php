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
use CodingWithBee\Bee\Exception\CliException;
use CodingWithBee\Bee\Internal\Arr;
use CodingWithBee\Bee\Internal\Json;

/**
 * Backend implemented by invoking the `bee-cli` executable.
 */
final class CliTransport implements Transport
{
    public function __construct(
        private readonly string $command = 'bee-cli',
        private readonly float $timeoutSeconds = 600.0,
    ) {
        if (trim($this->command) === '') {
            throw new \InvalidArgumentException('The bee-cli command must not be empty.');
        }
    }

    public function backend(): string
    {
        return 'cli';
    }

    public function version(): VersionInfo
    {
        $result = $this->run(['--version'], 'version');

        try {
            return VersionInfo::fromCli($result['stdout']);
        } catch (\InvalidArgumentException $exception) {
            throw $this->invalidOutput(['--version'], $result, 'version', $exception);
        }
    }

    public function listTools(): array
    {
        $args = ['--list-tools', '--json'];
        $payload = $this->jsonCommand($args, 'list-tools');

        if (!array_key_exists('tools', $payload)) {
            throw $this->invalidOutput(
                $this->commandLine($args),
                ['stdout' => Json::encode($payload), 'stderr' => '', 'exit_code' => 0],
                'list-tools',
            );
        }

        return Arr::strings($payload, 'tools');
    }

    public function listWorkspaces(): array
    {
        $payload = $this->jsonCommand(['--list-workspaces', '--json'], 'list-workspaces');
        $items = $this->listPayload($payload, 'workspaces', 'list-workspaces');

        return array_map(
            static fn (array $item): Workspace => Workspace::fromCli($item),
            $items,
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

        $args = ['--create-workspace', $directories[0], '--name', $name];

        foreach (array_slice($directories, 1) as $directory) {
            $args[] = '--directory';
            $args[] = $directory;
        }

        $args[] = '--json';

        $payload = $this->jsonCommand($args, 'create-workspace');
        $workspace = Workspace::fromCli($payload);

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

        $this->jsonCommand(['--delete-workspace', $idOrName, '--json'], 'delete-workspace');
    }

    public function listChats(string $workspace): array
    {
        $workspace = trim($workspace);

        if ($workspace === '') {
            throw new \InvalidArgumentException('The workspace must not be empty.');
        }

        $payload = $this->jsonCommand(
            ['--list-chats', '--workspace', $workspace, '--json'],
            'list-chats',
        );
        $items = $this->listPayload($payload, 'chats', 'list-chats');
        $fallback = Arr::string($payload, 'workspace', $workspace);

        return array_map(
            static fn (array $item): Chat => Chat::fromCli($item, $fallback),
            $items,
        );
    }

    public function createChat(string $workspace, string $title = ''): Chat
    {
        $workspace = trim($workspace);

        if ($workspace === '') {
            throw new \InvalidArgumentException('The workspace must not be empty.');
        }

        $payload = $this->jsonCommand(
            ['--create-chat', '--workspace', $workspace, '--name', $title, '--json'],
            'create-chat',
        );
        $chat = Chat::fromCli($payload, $workspace);

        if ($chat->id === '') {
            throw $this->invalidOutput(
                ['--create-chat', '--workspace', $workspace, '--name', $title, '--json'],
                ['stdout' => Json::encode($payload), 'stderr' => '', 'exit_code' => 0],
                'create-chat',
            );
        }

        return $chat;
    }

    public function getChat(string $chatId): Chat
    {
        $chatId = trim($chatId);

        if ($chatId === '') {
            throw new \InvalidArgumentException('The chat id must not be empty.');
        }

        $payload = $this->jsonCommand(['--show-chat', $chatId, '--json'], 'get-chat');
        $chat = Chat::fromCli($payload);

        if ($chat->id === '') {
            throw $this->invalidOutput(
                ['--show-chat', $chatId, '--json'],
                ['stdout' => Json::encode($payload), 'stderr' => '', 'exit_code' => 0],
                'get-chat',
            );
        }

        return $chat;
    }

    public function deleteChat(string $chatId): void
    {
        $chatId = trim($chatId);

        if ($chatId === '') {
            throw new \InvalidArgumentException('The chat id must not be empty.');
        }

        $this->jsonCommand(['--delete-chat', $chatId, '--json'], 'delete-chat');
    }

    public function sendMessage(
        string $chatId,
        string $prompt,
        ?MessageOptions $options = null,
    ): MessageResult {
        $options ??= new MessageOptions();
        $prepared = $this->prepareImages($options);
        $args = $this->promptArgs($chatId, $prompt, $options, $prepared['paths']);
        $command = $this->commandLine($args);

        try {
            $result = CliProcess::run($command, $this->timeoutSeconds);

            if ($result['exit_code'] !== 0) {
                throw $this->failure($command, $result, 'send-message');
            }

            $events = $this->parseEvents($result['stdout'], $command);
            $text = '';
            $errorMessage = null;
            $done = null;

            foreach ($events as $event) {
                if ($event->isTextDelta()) {
                    $text .= Arr::string($event->data, 'text');
                }

                if ($event->isError()) {
                    $errorMessage = $event->message() ?? 'The CLI reported an error.';
                }

                if ($event->isDone()) {
                    $done = $event;
                }
            }

            if ($errorMessage !== null) {
                throw new CliException(
                    $errorMessage,
                    $result['exit_code'],
                    'cli_error',
                    $command,
                    $result['stderr'],
                    $result['stdout'],
                );
            }

            if ($done === null) {
                throw $this->invalidOutput($command, $result, 'send-message');
            }

            if ($text === '') {
                $text = Arr::string($done->data, 'text');
            }

            if (!Arr::bool($done->data, 'ok', true) && !Arr::bool($done->data, 'cancelled')) {
                $message = Arr::string($done->data, 'error', 'The run failed.');

                throw new CliException(
                    $message,
                    $result['exit_code'],
                    'run_failed',
                    $command,
                    $result['stderr'],
                    $result['stdout'],
                );
            }

            return MessageResult::fromCli($chatId, $events, $text);
        } finally {
            $this->cleanupImages($prepared['temporary']);
        }
    }

    public function streamMessage(
        string $chatId,
        string $prompt,
        callable $onEvent,
        ?MessageOptions $options = null,
    ): void {
        $options ??= new MessageOptions();
        $prepared = $this->prepareImages($options);
        $args = $this->promptArgs($chatId, $prompt, $options, $prepared['paths']);
        $command = $this->commandLine($args);

        $errorMessage = null;
        $done = null;

        try {
            $result = CliProcess::runStreaming(
                $command,
                $this->timeoutSeconds,
                function (string $line) use ($command, $onEvent, &$errorMessage, &$done): void {
                    $payload = Json::tryObject($line);

                    if ($payload === null) {
                        throw new CliException(
                            'bee-cli emitted a line that is not valid JSON.',
                            1,
                            'invalid_output',
                            $command,
                            '',
                            $line,
                        );
                    }

                    $event = StreamEvent::fromArray($payload);
                    $onEvent($event);

                    if ($event->isError()) {
                        $errorMessage = $event->message() ?? 'The CLI reported an error.';
                    }

                    if ($event->isDone()) {
                        $done = $event;
                    }
                },
            );

            if ($result['exit_code'] !== 0) {
                throw $this->failure($command, $result, 'stream-message');
            }

            if ($errorMessage !== null) {
                throw new CliException(
                    $errorMessage,
                    $result['exit_code'],
                    'cli_error',
                    $command,
                    $result['stderr'],
                    $result['stdout'],
                );
            }

            if ($done === null) {
                throw $this->invalidOutput($command, $result, 'stream-message');
            }

            if (!Arr::bool($done->data, 'ok', true) && !Arr::bool($done->data, 'cancelled')) {
                $message = Arr::string($done->data, 'error', 'The run failed.');

                throw new CliException(
                    $message,
                    $result['exit_code'],
                    'run_failed',
                    $command,
                    $result['stderr'],
                    $result['stdout'],
                );
            }
        } finally {
            $this->cleanupImages($prepared['temporary']);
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

        $format = trim($format) !== '' ? trim($format) : 'auto';
        $path = tempnam(sys_get_temp_dir(), 'bee-import-');

        if ($path === false) {
            throw new \RuntimeException('Could not create a temporary import file.');
        }

        try {
            if (file_put_contents($path, $content) === false) {
                throw new \RuntimeException('Could not write the temporary import file.');
            }

            $payload = $this->jsonCommand([
                '--import-conversation',
                $path,
                '--chat',
                $chatId,
                '--conversation-format',
                $format,
                '--json',
            ], 'import-conversation');
        } finally {
            @unlink($path);
        }

        return ConversationImportResult::fromArray($payload, $chatId);
    }

    public function usage(): UsageSummary
    {
        return UsageSummary::fromArray(
            $this->jsonCommand(['--usage', '--json'], 'usage'),
        );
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

        $payload = $this->jsonCommand([
            '--set-compaction-model',
            $provider . ':' . $model,
            '--json',
        ], 'set-compaction-model');

        return CompactionModel::fromArray($payload, $provider, $model);
    }

    public function resetCompactionModel(): CompactionModel
    {
        return CompactionModel::fromArray(
            $this->jsonCommand(['--reset-compaction-model', '--json'], 'reset-compaction-model'),
        );
    }

    public function listPrompts(): array
    {
        $payload = $this->jsonCommand(['--list-prompts', '--json'], 'list-prompts');
        $items = $this->listPayload($payload, 'prompts', 'list-prompts');

        return array_map(
            static fn (array $item): PromptSummary => PromptSummary::fromArray($item),
            $items,
        );
    }

    public function getPrompt(string $key): Prompt
    {
        $key = $this->promptKey($key);

        return Prompt::fromArray(
            $this->jsonCommand(['--get-prompt', $key, '--json'], 'get-prompt'),
        );
    }

    public function createPrompt(string $key, string $prompt, string $label = ''): Prompt
    {
        $key = $this->promptKey($key);
        $args = ['--create-prompt', $key, '--prompt-text', $prompt];

        if ($label !== '') {
            $args[] = '--prompt-label';
            $args[] = $label;
        }

        $args[] = '--json';

        return Prompt::fromArray($this->jsonCommand($args, 'create-prompt'));
    }

    public function updatePrompt(string $key, string $prompt, string $label = ''): Prompt
    {
        $key = $this->promptKey($key);
        $args = ['--update-prompt', $key, '--prompt-text', $prompt];

        if ($label !== '') {
            $args[] = '--prompt-label';
            $args[] = $label;
        }

        $args[] = '--json';

        return Prompt::fromArray($this->jsonCommand($args, 'update-prompt'));
    }

    public function deletePrompt(string $key): void
    {
        $key = $this->promptKey($key);

        $this->jsonCommand(['--delete-prompt', $key, '--json'], 'delete-prompt');
    }

    public function checkUpdate(): UpdateInfo
    {
        $payload = $this->jsonCommand(['--check-update', '--json'], 'check-update');
        $info = UpdateInfo::fromArray($payload, 'bee-cli');

        if ($info->currentVersion === '' || $info->currentAgentVersion === '') {
            $version = $this->version();
            $info = $info->withCurrent($version->version, $version->agentVersion);
        }

        return $info;
    }

    public function update(?callable $onProgress = null): UpdateResult
    {
        $args = ['--update', '--json'];
        $command = $this->commandLine($args);
        $result = CliProcess::run($command, $this->timeoutSeconds);

        if ($result['exit_code'] !== 0) {
            throw $this->failure($command, $result, 'update');
        }

        $resultPayload = null;

        foreach ($this->parseJsonLines($result['stdout'], $command) as $payload) {
            $type = Arr::string($payload, 'type');
            $isProgress = $type === 'update_progress'
                || ($type === 'progress' && isset($payload['phase']))
                || (isset($payload['phase']) && !isset($payload['updated']));

            if ($isProgress) {
                if ($onProgress !== null) {
                    $onProgress(UpdateProgress::fromArray($payload));
                }

                continue;
            }

            if ($type === 'error') {
                throw new CliException(
                    Arr::string($payload, 'message', 'The update failed.'),
                    $result['exit_code'],
                    Arr::string($payload, 'code', 'cli_error'),
                    $command,
                    $result['stderr'],
                    $result['stdout'],
                );
            }

            if ($type === 'update' || isset($payload['updated'])) {
                $resultPayload = UpdateResult::fromArray($payload);

                foreach (Arr::objects($payload, 'progress') as $progress) {
                    if ($onProgress !== null) {
                        $onProgress(UpdateProgress::fromArray($progress));
                    }
                }
            }
        }

        if (!$resultPayload instanceof UpdateResult) {
            throw $this->invalidOutput($command, $result, 'update');
        }

        return $resultPayload;
    }

    /**
     * @param list<string> $args
     * @return array{stdout: string, stderr: string, exit_code: int}
     */
    private function run(array $args, string $operation): array
    {
        $command = $this->commandLine($args);
        $result = CliProcess::run($command, $this->timeoutSeconds);

        if ($result['exit_code'] !== 0) {
            throw $this->failure($command, $result, $operation);
        }

        return $result;
    }

    /**
     * @param list<string> $args
     * @return array<string, mixed>
     */
    private function jsonCommand(array $args, string $operation): array
    {
        $result = $this->run($args, $operation);
        $payload = Json::tryObject($result['stdout']);

        if ($payload === null) {
            throw $this->invalidOutput($this->commandLine($args), $result, $operation);
        }

        if (Arr::string($payload, 'type') === 'error') {
            throw new CliException(
                Arr::string($payload, 'message', 'The CLI reported an error.'),
                $result['exit_code'],
                Arr::string($payload, 'code', 'cli_error'),
                $this->commandLine($args),
                $result['stderr'],
                $result['stdout'],
            );
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     * @return list<array<string, mixed>>
     */
    private function listPayload(array $payload, string $key, string $operation): array
    {
        if (array_is_list($payload)) {
            return array_values(array_filter($payload, 'is_array'));
        }

        if (!array_key_exists($key, $payload)) {
            throw $this->invalidOutput(
                [],
                ['stdout' => Json::encode($payload), 'stderr' => '', 'exit_code' => 0],
                $operation,
            );
        }

        return Arr::objects($payload, $key);
    }

    /**
     * @param list<string> $args
     * @return list<string>
     */
    private function commandLine(array $args): array
    {
        return [$this->command, ...$args];
    }

    private function promptKey(string $key): string
    {
        if (trim($key) === '') {
            throw new \InvalidArgumentException('The prompt key must not be empty.');
        }

        return $key;
    }

    /**
     * @param list<string> $paths
     * @return list<string>
     */
    private function promptArgs(
        string $chatId,
        string $prompt,
        MessageOptions $options,
        array $paths,
    ): array {
        $chatId = trim($chatId);

        if ($chatId === '') {
            throw new \InvalidArgumentException('The chat id must not be empty.');
        }

        $args = ['--prompt', $prompt, '--chat', $chatId];

        if ($options->provider !== null && $options->provider !== '') {
            $args[] = '--provider';
            $args[] = $options->provider;
        }

        if ($options->model !== null && $options->model !== '') {
            $args[] = '--model';
            $args[] = $options->model;
        }

        foreach ($paths as $path) {
            $args[] = '--image';
            $args[] = $path;
        }

        if ($options->yes) {
            $args[] = '--yes';
        }

        $args[] = '--json';

        return $args;
    }

    /**
     * @return array{paths: list<string>, temporary: list<string>}
     */
    private function prepareImages(MessageOptions $options): array
    {
        $paths = [];
        $temporary = [];

        foreach ($options->imageSpecs() as $spec) {
            if (isset($spec['path'])) {
                $paths[] = $spec['path'];

                continue;
            }

            if (isset($spec['data'])) {
                $bytes = $this->decodeDataUrl($spec['data']);
            } else {
                $decoded = base64_decode($spec['base64'] ?? '', true);

                if ($decoded === false) {
                    throw new \InvalidArgumentException('The base64 image is not valid.');
                }

                $bytes = $decoded;
            }

            $file = tempnam(sys_get_temp_dir(), 'bee-sdk-');

            if ($file === false || file_put_contents($file, $bytes) === false) {
                throw new \RuntimeException('Could not write a temporary image file.');
            }

            $paths[] = $file;
            $temporary[] = $file;
        }

        return ['paths' => $paths, 'temporary' => $temporary];
    }

    private function decodeDataUrl(string $data): string
    {
        if (preg_match('/^data:([^;,]*)(;base64)?,(.*)$/s', $data, $matches) !== 1) {
            throw new \InvalidArgumentException('The image data must be a data URL.');
        }

        if (($matches[2] ?? '') !== ';base64') {
            throw new \InvalidArgumentException('The image data URL must be base64 encoded.');
        }

        $decoded = base64_decode($matches[3], true);

        if ($decoded === false) {
            throw new \InvalidArgumentException('The image data URL contains invalid base64.');
        }

        return $decoded;
    }

    /**
     * @param list<string> $files
     */
    private function cleanupImages(array $files): void
    {
        foreach ($files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * @param list<string> $command
     * @return list<StreamEvent>
     */
    private function parseEvents(string $stdout, array $command): array
    {
        $events = [];

        foreach ($this->parseJsonLines($stdout, $command) as $payload) {
            $events[] = StreamEvent::fromArray($payload);
        }

        return $events;
    }

    /**
     * Parse one JSON document or newline-delimited JSON without skipping
     * malformed lines.
     *
     * @param list<string> $command
     * @return list<array<string, mixed>>
     */
    private function parseJsonLines(string $stdout, array $command): array
    {
        $trimmed = trim($stdout);

        if ($trimmed === '') {
            return [];
        }

        $whole = Json::tryObject($trimmed);

        if ($whole !== null) {
            return [$whole];
        }

        $objects = [];

        foreach (preg_split('/\r\n|\r|\n/', $trimmed) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }

            $payload = Json::tryObject($line);

            if ($payload === null) {
                throw new CliException(
                    'bee-cli emitted a line that is not valid JSON.',
                    1,
                    'invalid_output',
                    $command,
                    '',
                    $line,
                );
            }

            $objects[] = $payload;
        }

        return $objects;
    }

    /**
     * @param list<string> $command
     * @param array{stdout: string, stderr: string, exit_code: int} $result
     */
    private function failure(array $command, array $result, string $operation): CliException
    {
        $message = '';
        $code = 'cli_error';

        foreach (array_reverse(Json::objects($result['stdout'])) as $payload) {
            $type = Arr::string($payload, 'type');

            if ($type !== 'error' && !array_key_exists('message', $payload)) {
                continue;
            }

            $message = Arr::string($payload, 'message');
            $code = Arr::string($payload, 'code', 'cli_error');

            break;
        }

        if ($message === '') {
            $message = trim($result['stderr']);
        }

        if ($message === '') {
            $message = sprintf(
                'bee-cli failed with exit code %d while running %s.',
                $result['exit_code'],
                $operation,
            );
        }

        return new CliException(
            $message,
            $result['exit_code'],
            $code,
            $command,
            $result['stderr'],
            $result['stdout'],
        );
    }

    /**
     * @param list<string> $command
     * @param array{stdout: string, stderr: string, exit_code: int} $result
     */
    private function invalidOutput(
        array $command,
        array $result,
        string $operation,
        ?\Throwable $previous = null,
    ): CliException {
        return new CliException(
            sprintf('Unexpected output from bee-cli while running %s.', $operation),
            1,
            'invalid_output',
            $command,
            $result['stderr'],
            $result['stdout'],
            $previous,
        );
    }
}
