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
use CodingWithBee\Bee\Dto\UpdateInfo;
use CodingWithBee\Bee\Dto\UpdateProgress;
use CodingWithBee\Bee\Dto\UpdateResult;
use CodingWithBee\Bee\Dto\UsageSummary;
use CodingWithBee\Bee\Dto\VersionInfo;
use CodingWithBee\Bee\Dto\Workspace;

/**
 * Backend contract implemented by the CLI and HTTP transports.
 */
interface Transport
{
    public function backend(): string;

    public function version(): VersionInfo;

    /**
     * @return list<string>
     */
    public function listTools(): array;

    /**
     * @return list<Workspace>
     */
    public function listWorkspaces(): array;

    /**
     * @param list<string> $directories
     */
    public function createWorkspace(string $name, array $directories): Workspace;

    public function deleteWorkspace(string $idOrName): void;

    /**
     * @return list<Chat>
     */
    public function listChats(string $workspace): array;

    public function createChat(string $workspace, string $title = ''): Chat;

    public function getChat(string $chatId): Chat;

    public function deleteChat(string $chatId): void;

    public function sendMessage(
        string $chatId,
        string $prompt,
        ?MessageOptions $options = null,
    ): MessageResult;

    /**
     * @param callable(\CodingWithBee\Bee\Dto\StreamEvent): void $onEvent
     */
    public function streamMessage(
        string $chatId,
        string $prompt,
        callable $onEvent,
        ?MessageOptions $options = null,
    ): void;

    public function importConversation(
        string $chatId,
        string $content,
        string $format = 'auto',
    ): ConversationImportResult;

    public function usage(): UsageSummary;

    public function setCompactionModel(string $provider, string $model): CompactionModel;

    public function resetCompactionModel(): CompactionModel;

    /**
     * @return list<PromptSummary>
     */
    public function listPrompts(): array;

    public function getPrompt(string $key): Prompt;

    public function createPrompt(string $key, string $prompt, string $label = ''): Prompt;

    public function updatePrompt(string $key, string $prompt, string $label = ''): Prompt;

    public function deletePrompt(string $key): void;

    public function checkUpdate(): UpdateInfo;

    /**
     * @param (callable(UpdateProgress): void)|null $onProgress
     */
    public function update(?callable $onProgress = null): UpdateResult;
}
