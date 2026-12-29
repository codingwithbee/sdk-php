<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Tests;

use CodingWithBee\Bee\Dto\Chat;
use CodingWithBee\Bee\Dto\MessageOptions;
use CodingWithBee\Bee\Dto\MessageResult;
use CodingWithBee\Bee\Dto\Prompt;
use CodingWithBee\Bee\Dto\PromptSummary;
use CodingWithBee\Bee\Dto\StreamEvent;
use CodingWithBee\Bee\Dto\UpdateInfo;
use CodingWithBee\Bee\Dto\UpdateProgress;
use CodingWithBee\Bee\Dto\UpdateResult;
use CodingWithBee\Bee\Dto\VersionInfo;
use CodingWithBee\Bee\Dto\Workspace;
use CodingWithBee\Bee\Exception\ApiException;
use CodingWithBee\Bee\Exception\CliException;
use PHPUnit\Framework\TestCase;

final class DtoTest extends TestCase
{
    public function testVersionInfoParsesCliText(): void
    {
        $info = VersionInfo::fromCli("bee-cli 0.5.0 (agent 0.2.0)\n");

        self::assertSame('bee-cli', $info->frontend);
        self::assertSame('0.5.0', $info->version);
        self::assertSame('0.2.0', $info->agentVersion);
        self::assertSame('cli', $info->backend);
    }

    public function testVersionInfoParsesCliJson(): void
    {
        $info = VersionInfo::fromCli('{"version":"0.6.0","agent_version":"0.3.0"}');

        self::assertSame('0.6.0', $info->version);
        self::assertSame('0.3.0', $info->agentVersion);
    }

    public function testVersionInfoParsesApiPayload(): void
    {
        $info = VersionInfo::fromApi([
            'api_version' => '0.1.0',
            'agent_version' => '0.2.0',
            'api_path_version' => 'v1',
        ]);

        self::assertSame('bee-api', $info->frontend);
        self::assertSame('0.1.0', $info->version);
        self::assertSame('0.2.0', $info->agentVersion);
        self::assertSame('api', $info->backend);
    }

    public function testVersionInfoRejectsUnknownCliOutput(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        VersionInfo::fromCli('something else');
    }

    public function testWorkspaceFallsBackToItsNameAsId(): void
    {
        $workspace = Workspace::fromCli([
            'name' => 'demo',
            'path' => '/tmp/demo',
            'directories' => ['/tmp/demo', '/tmp/other'],
        ]);

        self::assertSame('demo', $workspace->id);
        self::assertSame('demo', $workspace->name);
        self::assertSame(['/tmp/demo', '/tmp/other'], $workspace->directories);
    }

    public function testWorkspaceUsesPathWhenDirectoriesAreMissing(): void
    {
        $workspace = Workspace::fromApi([
            'id' => 'ws_1',
            'name' => 'demo',
            'path' => '/tmp/demo',
        ]);

        self::assertSame('ws_1', $workspace->id);
        self::assertSame(['/tmp/demo'], $workspace->directories);
    }

    public function testChatParsesApiSummaryAndDetail(): void
    {
        $summary = Chat::fromApi([
            'id' => 'chat_1',
            'workspace_id' => 'ws_1',
            'title' => 'First',
        ]);

        self::assertSame('chat_1', $summary->id);
        self::assertSame('ws_1', $summary->workspaceId);
        self::assertSame('First', $summary->title);

        $detail = Chat::fromApi([
            'conversation' => [
                'id' => 'chat_2',
                'workspace_id' => 'ws_2',
                'title' => 'Second',
            ],
        ]);

        self::assertSame('chat_2', $detail->id);
        self::assertSame('ws_2', $detail->workspaceId);
    }

    public function testChatParsesCliDetailProjectAsWorkspace(): void
    {
        $chat = Chat::fromCli([
            'type' => 'chat',
            'conversation' => [
                'id' => 'chat_3',
                'project' => '/tmp/demo',
                'title' => 'Third',
            ],
        ]);

        self::assertSame('chat_3', $chat->id);
        self::assertSame('/tmp/demo', $chat->workspaceId);
        self::assertSame('Third', $chat->title);
    }

    public function testMessageOptionsBuildersAreImmutable(): void
    {
        $options = new MessageOptions();
        $configured = $options
            ->withProvider('deepseek')
            ->withModel('deepseek-chat')
            ->withYes();

        self::assertNull($options->provider);
        self::assertFalse($options->yes);
        self::assertSame('deepseek', $configured->provider);
        self::assertSame('deepseek-chat', $configured->model);
        self::assertTrue($configured->yes);
    }

    public function testMessageOptionsMapsToApiPayload(): void
    {
        $options = new MessageOptions(
            provider: 'deepseek',
            model: 'deepseek-chat',
            yes: true,
            images: [
                '/tmp/screenshot.png',
                ['data' => 'data:image/png;base64,AAAA', 'name' => 'inline'],
            ],
        );

        self::assertSame([
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'auto_approve' => true,
            'images' => [
                ['path' => '/tmp/screenshot.png'],
                ['data' => 'data:image/png;base64,AAAA', 'name' => 'inline'],
            ],
        ], $options->toApiPayload());
    }

    public function testMessageOptionsRejectsAmbiguousImages(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new MessageOptions(images: [['path' => '/tmp/a.png', 'base64' => 'AAAA']]))
            ->toApiPayload();
    }

    public function testMessageOptionsFromArrayUsesAutoApproveAlias(): void
    {
        $options = MessageOptions::fromArray([
            'provider' => 'p',
            'model' => 'm',
            'auto_approve' => true,
            'images' => ['/tmp/a.png'],
        ]);

        self::assertTrue($options->yes);
        self::assertSame('p', $options->provider);
        self::assertSame('m', $options->model);
    }

    public function testStreamEventExposesTypeAndCompleteData(): void
    {
        $event = StreamEvent::fromArray([
            'protocol' => 'bee.stream',
            'version' => 1,
            'type' => 'message_delta',
            'sequence' => 3,
            'text' => 'hi',
        ]);

        self::assertSame('message_delta', $event->type);
        self::assertSame('message_delta', $event->data['type']);
        self::assertSame('hi', $event->message());
        self::assertSame(3, $event->sequence());
        self::assertTrue($event->isTextDelta());
        self::assertFalse($event->isDone());
    }

    public function testStreamEventHandlesMissingType(): void
    {
        $event = StreamEvent::fromArray(['text' => 'hello']);

        self::assertSame('unknown', $event->type);
        self::assertSame('unknown', $event->data['type']);
    }

    public function testMessageResultHydratesApiResponse(): void
    {
        $result = MessageResult::fromApi([
            'chat' => 'chat_1',
            'text' => 'Hello',
        ]);

        self::assertSame('chat_1', $result->chatId);
        self::assertSame('Hello', $result->text);
        self::assertSame([], $result->events);
    }

    public function testMessageResultUsesDoneEventChatId(): void
    {
        $events = [
            StreamEvent::fromArray(['type' => 'message_delta', 'text' => 'Hi']),
            StreamEvent::fromArray(['type' => 'done', 'chat' => 'chat_done', 'ok' => true]),
        ];

        $result = MessageResult::fromCli('chat_arg', $events, 'Hi');

        self::assertSame('chat_done', $result->chatId);
        self::assertSame('Hi', $result->text);
        self::assertSame(['message_delta', 'done'], $result->eventTypes());
        self::assertNotNull($result->doneEvent());
    }

    public function testUpdateInfoComputesAvailabilityFromVersions(): void
    {
        $info = UpdateInfo::fromArray([
            'frontend' => 'bee-cli',
            'current_version' => '0.5.0',
            'latest_version' => '0.6.0',
            'current_agent_version' => '0.2.0',
            'latest_agent_version' => '0.2.0',
        ]);

        self::assertTrue($info->available);
        self::assertTrue($info->frontendNeedsUpdate());
        self::assertFalse($info->agentNeedsUpdate());
    }

    public function testUpdateInfoFillsMissingCurrentVersions(): void
    {
        $info = UpdateInfo::fromArray([
            'frontend' => 'bee-cli',
            'latest_version' => '0.6.0',
            'latest_agent_version' => '0.3.0',
        ]);

        self::assertFalse($info->available);

        $filled = $info->withCurrent('0.5.0', '0.2.0');

        self::assertTrue($filled->available);
        self::assertSame('0.5.0', $filled->currentVersion);
        self::assertSame('0.2.0', $filled->currentAgentVersion);
    }

    public function testUpdateProgressNormalizesAliasesAndPercent(): void
    {
        $progress = UpdateProgress::fromArray([
            'phase' => 'downloading',
            'downloaded' => 25,
            'total_bytes' => 100,
        ]);

        self::assertTrue($progress->isDownloading());
        self::assertFalse($progress->isInstalling());
        self::assertSame(25, $progress->received);
        self::assertSame(100, $progress->total);
        self::assertSame(25.0, $progress->percent());
        self::assertFalse($progress->isComplete());
    }

    public function testUpdateProgressSupportsInstallingWithoutTotal(): void
    {
        $progress = UpdateProgress::fromArray(['phase' => 'installing', 'received' => 10]);

        self::assertTrue($progress->isInstalling());
        self::assertNull($progress->percent());
        self::assertFalse($progress->isComplete());
    }

    public function testUpdateResultHydratesPayload(): void
    {
        $result = UpdateResult::fromArray([
            'updated' => true,
            'restart_required' => true,
            'version' => '0.6.0',
            'message' => 'Restart Bee.',
        ]);

        self::assertTrue($result->updated);
        self::assertTrue($result->restartRequired);
        self::assertSame('0.6.0', $result->version);
        self::assertSame('Restart Bee.', $result->message);
    }

    public function testPromptSummaryParsesMetadata(): void
    {
        $summary = PromptSummary::fromArray([
            'key' => 'system',
            'label' => 'System prompt',
            'is_protected' => true,
            'builtin' => true,
            'updated_at' => '2026-12-18T00:00:00.000Z',
        ]);

        self::assertSame('system', $summary->key);
        self::assertSame('System prompt', $summary->label);
        self::assertTrue($summary->isProtected);
        self::assertTrue($summary->builtin);
        self::assertSame('2026-12-18T00:00:00.000Z', $summary->updatedAt);
    }

    public function testPromptParsesBodyAndFlags(): void
    {
        $prompt = Prompt::fromArray([
            'key' => 'reviewer',
            'label' => 'Reviewer',
            'prompt' => 'Review every change.',
            'is_protected' => false,
            'builtin' => false,
            'updated_at' => '2026-12-18T00:00:00.000Z',
        ]);

        self::assertSame('reviewer', $prompt->key);
        self::assertSame('Reviewer', $prompt->label);
        self::assertSame('Review every change.', $prompt->prompt);
        self::assertFalse($prompt->isProtected);
        self::assertFalse($prompt->builtin);
        self::assertSame('2026-12-18T00:00:00.000Z', $prompt->updatedAt);
    }

    public function testPromptDefaultsMissingOptionalMetadata(): void
    {
        $prompt = Prompt::fromArray([
            'key' => 'reviewer',
            'prompt' => 'Review every change.',
        ]);

        self::assertSame('', $prompt->label);
        self::assertFalse($prompt->isProtected);
        self::assertFalse($prompt->builtin);
        self::assertSame('', $prompt->updatedAt);
    }

    public function testApiExceptionParsesFlatErrorEnvelope(): void
    {
        $exception = ApiException::fromResponse(404, json_encode([
            'code' => 'chat_not_found',
            'message' => 'No such chat.',
            'details' => ['id' => 'missing'],
        ], JSON_THROW_ON_ERROR));

        self::assertSame(404, $exception->status);
        self::assertSame(404, $exception->status());
        self::assertSame(404, $exception->getStatusCode());
        self::assertSame('chat_not_found', $exception->errorCode);
        self::assertSame('chat_not_found', $exception->code());
        self::assertSame('No such chat.', $exception->getMessage());
        self::assertSame(['id' => 'missing'], $exception->details);
        self::assertSame(404, $exception->getCode());
    }

    public function testApiExceptionParsesNestedErrorEnvelope(): void
    {
        $exception = ApiException::fromResponse(409, json_encode([
            'error' => ['code' => 'conflict', 'message' => 'Already exists.'],
        ], JSON_THROW_ON_ERROR));

        self::assertSame('conflict', $exception->errorCode());
        self::assertSame('Already exists.', $exception->getMessage());
    }

    public function testApiExceptionFallsBackForPlainTextBodies(): void
    {
        $exception = ApiException::fromResponse(500, 'boom', 'Internal Server Error');

        self::assertSame(500, $exception->status());
        self::assertSame('http_error', $exception->errorCode());
        self::assertSame('boom', $exception->getMessage());
    }

    public function testCliExceptionExposesCommandAndExitCode(): void
    {
        $exception = new CliException(
            'The run failed.',
            2,
            'run_failed',
            ['bee-cli', '--prompt', 'hello world', '--json'],
            'stderr text',
            'stdout text',
        );

        self::assertSame(2, $exception->status);
        self::assertSame(2, $exception->exitCode);
        self::assertSame('run_failed', $exception->errorCode);
        self::assertSame('stderr text', $exception->stderr);
        self::assertSame('stdout text', $exception->stdout);
        self::assertSame(['bee-cli', '--prompt', 'hello world', '--json'], $exception->command);
        self::assertSame('bee-cli --prompt "hello world" --json', $exception->commandLine());
    }
}
