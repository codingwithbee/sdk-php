<?php

declare(strict_types=1);

namespace CodingWithBee\Bee;

use CodingWithBee\Bee\Dto\Chat;
use CodingWithBee\Bee\Dto\CompactionModel;
use CodingWithBee\Bee\Dto\ConversationImportResult;
use CodingWithBee\Bee\Dto\MessageOptions;
use CodingWithBee\Bee\Dto\MessageResult;
use CodingWithBee\Bee\Dto\Prompt;
use CodingWithBee\Bee\Dto\PromptSummary;
use CodingWithBee\Bee\Dto\UpdateInfo;
use CodingWithBee\Bee\Dto\UpdateResult;
use CodingWithBee\Bee\Dto\UsageSummary;
use CodingWithBee\Bee\Dto\VersionInfo;
use CodingWithBee\Bee\Dto\Workspace;
use CodingWithBee\Bee\Transport\ApiTransport;
use CodingWithBee\Bee\Transport\CliTransport;
use CodingWithBee\Bee\Transport\Transport;

/**
 * Official PHP client for the Bee agent.
 *
 * One client talks to exactly one backend at a time. CLI mode (the default)
 * delegates to `bee-cli`; API mode speaks the `/v1` REST API. Call `useCli()`
 * or `useApi()` at any time to switch; switching resets the transport.
 */
final class Client
{
    /** Released Bee PHP SDK version. */
    public const VERSION = '0.3.0';

    private Transport $transport;

    public function __construct()
    {
        $this->transport = new CliTransport();
    }

    /**
     * Use the local `bee-cli` executable.
     */
    public function useCli(string $command = 'bee-cli'): self
    {
        $this->transport = new CliTransport($command);

        return $this;
    }

    /**
     * Use the local Bee REST API.
     */
    public function useApi(string $baseUrl = 'http://127.0.0.1:8787'): self
    {
        $this->transport = new ApiTransport($baseUrl);

        return $this;
    }

    /**
     * Active backend: `cli` or `api`.
     */
    public function backend(): string
    {
        return $this->transport->backend();
    }

    public function version(): VersionInfo
    {
        return $this->transport->version();
    }

    /**
     * @return list<string>
     */
    public function listTools(): array
    {
        return $this->transport->listTools();
    }

    /**
     * @return list<Workspace>
     */
    public function listWorkspaces(): array
    {
        return $this->transport->listWorkspaces();
    }

    /**
     * @param list<string> $directories At least one directory; the first is primary.
     */
    public function createWorkspace(string $name, array $directories): Workspace
    {
        return $this->transport->createWorkspace($name, $directories);
    }

    public function deleteWorkspace(string $idOrName): void
    {
        $this->transport->deleteWorkspace($idOrName);
    }

    /**
     * @return list<Chat>
     */
    public function listChats(string $workspace): array
    {
        return $this->transport->listChats($workspace);
    }

    public function createChat(string $workspace, string $title = ''): Chat
    {
        return $this->transport->createChat($workspace, $title);
    }

    public function getChat(string $chatId): Chat
    {
        return $this->transport->getChat($chatId);
    }

    public function deleteChat(string $chatId): void
    {
        $this->transport->deleteChat($chatId);
    }

    public function sendMessage(
        string $chatId,
        string $prompt,
        ?MessageOptions $options = null,
    ): MessageResult {
        return $this->transport->sendMessage($chatId, $prompt, $options);
    }

    /**
     * Stream a prompt. `$onEvent` receives every `bee.stream` v1 event.
     *
     * @param callable(\CodingWithBee\Bee\Dto\StreamEvent): void $onEvent
     */
    public function streamMessage(
        string $chatId,
        string $prompt,
        callable $onEvent,
    ): void {
        $this->transport->streamMessage($chatId, $prompt, $onEvent);
    }

    public function importConversation(
        string $chatId,
        string $content,
        string $format = 'auto',
    ): ConversationImportResult {
        return $this->transport->importConversation($chatId, $content, $format);
    }

    public function usage(): UsageSummary
    {
        return $this->transport->usage();
    }

    public function setCompactionModel(string $provider, string $model): CompactionModel
    {
        return $this->transport->setCompactionModel($provider, $model);
    }

    public function resetCompactionModel(): CompactionModel
    {
        return $this->transport->resetCompactionModel();
    }

    /**
     * @return list<PromptSummary>
     */
    public function listPrompts(): array
    {
        return $this->transport->listPrompts();
    }

    public function getPrompt(string $key): Prompt
    {
        return $this->transport->getPrompt($key);
    }

    public function createPrompt(string $key, string $prompt, string $label = ''): Prompt
    {
        return $this->transport->createPrompt($key, $prompt, $label);
    }

    public function updatePrompt(string $key, string $prompt, string $label = ''): Prompt
    {
        return $this->transport->updatePrompt($key, $prompt, $label);
    }

    public function deletePrompt(string $key): void
    {
        $this->transport->deletePrompt($key);
    }

    public function checkUpdate(): UpdateInfo
    {
        return $this->transport->checkUpdate();
    }

    /**
     * Install the latest version through the selected backend.
     *
     * @param (callable(\CodingWithBee\Bee\Dto\UpdateProgress): void)|null $onProgress
     */
    public function update(?callable $onProgress = null): UpdateResult
    {
        return $this->transport->update($onProgress);
    }
}
