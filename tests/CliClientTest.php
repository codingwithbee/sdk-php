<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Tests;

use CodingWithBee\Bee\Dto\MessageOptions;
use CodingWithBee\Bee\Dto\StreamEvent;
use CodingWithBee\Bee\Exception\CliException;
use CodingWithBee\Bee\Tests\Support\FakeCli;
use CodingWithBee\Bee\Transport\CliTransport;

final class CliClientTest extends CliTestCase
{
    public function testVersionParsesCliText(): void
    {
        FakeCli::scenario([
            'version' => ['stdout' => "bee-cli 0.5.0 (agent 0.2.0)\n"],
        ]);

        $info = $this->client->version();

        self::assertSame('cli', $info->backend);
        self::assertSame('bee-cli', $info->frontend);
        self::assertSame('0.5.0', $info->version);
        self::assertSame('0.2.0', $info->agentVersion);
        self::assertSame(['--version'], FakeCli::lastArgs());
    }

    public function testVersionParsesCliJson(): void
    {
        FakeCli::scenario([
            'version' => [
                'stdout' => '{"version":"0.5.0","agent_version":"0.2.0"}',
            ],
        ]);

        self::assertSame('0.5.0', $this->client->version()->version);
    }

    public function testListToolsUsesJsonFlag(): void
    {
        FakeCli::scenario([
            'list-tools' => [
                'stdout' => '{"type":"tools","tools":["read_file","write_file"]}',
            ],
        ]);

        self::assertSame(['read_file', 'write_file'], $this->client->listTools());
        self::assertSame(['--list-tools', '--json'], FakeCli::lastArgs());
    }

    public function testListWorkspacesParsesCliShape(): void
    {
        FakeCli::scenario([
            'list-workspaces' => [
                'stdout' => json_encode([
                    'type' => 'workspaces',
                    'workspaces' => [[
                        'name' => 'demo',
                        'path' => '/tmp/demo',
                        'directories' => ['/tmp/demo', '/tmp/extra'],
                        'icon' => 'folder',
                    ]],
                ], JSON_THROW_ON_ERROR),
            ],
        ]);

        $workspaces = $this->client->listWorkspaces();

        self::assertCount(1, $workspaces);
        self::assertSame('demo', $workspaces[0]->id);
        self::assertSame('demo', $workspaces[0]->name);
        self::assertSame(['/tmp/demo', '/tmp/extra'], $workspaces[0]->directories);
        self::assertSame(['--list-workspaces', '--json'], FakeCli::lastArgs());
    }

    public function testCreateWorkspacePassesPrimaryAndExtraDirectories(): void
    {
        FakeCli::scenario([
            'create-workspace' => [
                'stdout' => json_encode([
                    'type' => 'workspace_created',
                    'path' => '/tmp/a',
                    'name' => 'demo',
                    'directories' => ['/tmp/a', '/tmp/b'],
                    'icon' => 'folder',
                ], JSON_THROW_ON_ERROR),
            ],
        ]);

        $workspace = $this->client->createWorkspace('demo', ['/tmp/a', '/tmp/b']);

        self::assertSame('demo', $workspace->name);
        self::assertSame(['/tmp/a', '/tmp/b'], $workspace->directories);
        self::assertSame([
            '--create-workspace',
            '/tmp/a',
            '--name',
            'demo',
            '--directory',
            '/tmp/b',
            '--json',
        ], FakeCli::lastArgs());
    }

    public function testCreateWorkspaceWithOnlyAPrimaryDirectoryOmitsExtraFlags(): void
    {
        FakeCli::scenario([
            'create-workspace' => [
                'stdout' => '{"type":"workspace_created","path":"/tmp/solo","name":"solo","directories":["/tmp/solo"]}',
            ],
        ]);

        $workspace = $this->client->createWorkspace('solo', ['/tmp/solo']);

        self::assertSame(['/tmp/solo'], $workspace->directories);
        self::assertSame([
            '--create-workspace',
            '/tmp/solo',
            '--name',
            'solo',
            '--json',
        ], FakeCli::lastArgs());
    }

    public function testCreateWorkspaceRequiresDirectories(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->client->createWorkspace('demo', []);
    }

    public function testCreateWorkspaceRequiresName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->client->createWorkspace('', ['/tmp/a']);
    }

    public function testDeleteWorkspaceUsesIdOrName(): void
    {
        FakeCli::scenario([
            'delete-workspace' => [
                'stdout' => '{"type":"workspace_deleted","name":"demo","path":"/tmp/demo"}',
            ],
        ]);

        $this->client->deleteWorkspace('demo');

        self::assertSame(['--delete-workspace', 'demo', '--json'], FakeCli::lastArgs());
    }

    public function testListChatsParsesCliShape(): void
    {
        FakeCli::scenario([
            'list-chats' => [
                'stdout' => json_encode([
                    'type' => 'chats',
                    'workspace' => 'demo',
                    'path' => '/tmp/demo',
                    'chats' => [[
                        'id' => 'chat_1',
                        'title' => 'First',
                        'updated_at' => '2026-12-05T00:00:00.000Z',
                        'provider' => 'deepseek',
                        'model' => 'deepseek-chat',
                    ]],
                ], JSON_THROW_ON_ERROR),
            ],
        ]);

        $chats = $this->client->listChats('demo');

        self::assertCount(1, $chats);
        self::assertSame('chat_1', $chats[0]->id);
        self::assertSame('demo', $chats[0]->workspaceId);
        self::assertSame('First', $chats[0]->title);
        self::assertSame(['--list-chats', '--workspace', 'demo', '--json'], FakeCli::lastArgs());
    }

    public function testCreateChatPassesWorkspaceAndTitle(): void
    {
        FakeCli::scenario([
            'create-chat' => [
                'stdout' => '{"type":"chat_created","id":"chat_2","workspace":"/tmp/demo","title":"New chat"}',
            ],
        ]);

        $chat = $this->client->createChat('demo', 'New chat');

        self::assertSame('chat_2', $chat->id);
        self::assertSame('/tmp/demo', $chat->workspaceId);
        self::assertSame('New chat', $chat->title);
        self::assertSame([
            '--create-chat',
            '--workspace',
            'demo',
            '--name',
            'New chat',
            '--json',
        ], FakeCli::lastArgs());
    }

    public function testGetChatParsesTranscriptEnvelope(): void
    {
        FakeCli::scenario([
            'get-chat' => [
                'stdout' => json_encode([
                    'type' => 'chat',
                    'conversation' => [
                        'id' => 'chat_1',
                        'project' => '/tmp/demo',
                        'title' => 'First',
                    ],
                    'messages' => [],
                    'stats' => [],
                    'errors' => [],
                ], JSON_THROW_ON_ERROR),
            ],
        ]);

        $chat = $this->client->getChat('chat_1');

        self::assertSame('chat_1', $chat->id);
        self::assertSame('/tmp/demo', $chat->workspaceId);
        self::assertSame('First', $chat->title);
        self::assertSame(['--show-chat', 'chat_1', '--json'], FakeCli::lastArgs());
    }

    public function testDeleteChatUsesChatId(): void
    {
        FakeCli::scenario([
            'delete-chat' => ['stdout' => '{"type":"chat_deleted","id":"chat_1"}'],
        ]);

        $this->client->deleteChat('chat_1');

        self::assertSame(['--delete-chat', 'chat_1', '--json'], FakeCli::lastArgs());
    }

    public function testSendMessageAggregatesDeltasAndOptions(): void
    {
        FakeCli::scenario([
            'prompt' => [
                'stdout_lines' => [
                    self::event(['type' => 'message_delta', 'sequence' => 0, 'text' => 'Hel']),
                    self::event(['type' => 'message_delta', 'sequence' => 1, 'text' => 'lo']),
                    self::event([
                        'type' => 'done',
                        'sequence' => 2,
                        'ok' => true,
                        'cancelled' => false,
                        'chat' => 'chat_1',
                    ]),
                ],
            ],
        ]);

        $options = new MessageOptions(
            provider: 'deepseek',
            model: 'deepseek-chat',
            yes: true,
        );

        $result = $this->client->sendMessage('chat_1', 'Hello', $options);

        self::assertSame('chat_1', $result->chatId);
        self::assertSame('Hello', $result->text);
        self::assertSame(['message_delta', 'message_delta', 'done'], $result->eventTypes());
        self::assertSame([
            '--prompt',
            'Hello',
            '--chat',
            'chat_1',
            '--provider',
            'deepseek',
            '--model',
            'deepseek-chat',
            '--yes',
            '--json',
        ], FakeCli::lastArgs());
    }

    public function testSendMessageFallsBackToDoneEventText(): void
    {
        FakeCli::scenario([
            'prompt' => [
                'stdout_lines' => [
                    self::event([
                        'type' => 'done',
                        'ok' => true,
                        'cancelled' => false,
                        'chat' => 'chat_1',
                        'text' => 'Final answer',
                    ]),
                ],
            ],
        ]);

        $result = $this->client->sendMessage('chat_1', 'Hello');

        self::assertSame('Final answer', $result->text);
    }

    public function testSendMessageForwardsImagePaths(): void
    {
        FakeCli::scenario([
            'prompt' => [
                'stdout_lines' => [
                    self::event(['type' => 'done', 'ok' => true, 'chat' => 'chat_1']),
                ],
            ],
        ]);

        $this->client->sendMessage(
            'chat_1',
            'Describe',
            new MessageOptions(images: ['/tmp/screenshot.png']),
        );

        self::assertContains('--image', FakeCli::lastArgs());
        self::assertContains('/tmp/screenshot.png', FakeCli::lastArgs());
    }

    public function testSendMessageMaterializesAndCleansBase64Images(): void
    {
        FakeCli::scenario([
            'prompt' => [
                'stdout_lines' => [
                    self::event(['type' => 'done', 'ok' => true, 'chat' => 'chat_1']),
                ],
            ],
        ]);

        $this->client->sendMessage(
            'chat_1',
            'Describe',
            new MessageOptions(images: [[
                'data' => 'data:image/png;base64,' . base64_encode('PNGDATA'),
                'name' => 'inline.png',
            ]]),
        );

        $call = FakeCli::calls()[0];
        self::assertCount(1, $call['images']);
        self::assertTrue($call['images'][0]['exists']);
        self::assertSame(7, $call['images'][0]['size']);
        self::assertFileDoesNotExist($call['images'][0]['path']);
    }

    public function testSendMessageSurfacesErrorEvents(): void
    {
        FakeCli::scenario([
            'prompt' => [
                'stdout' => '{"type":"error","message":"Provider failed."}',
            ],
        ]);

        try {
            $this->client->sendMessage('chat_1', 'Hello');
            self::fail('Expected a CliException.');
        } catch (CliException $exception) {
            self::assertSame('Provider failed.', $exception->getMessage());
            self::assertSame('cli_error', $exception->errorCode());
        }
    }

    public function testSendMessageSurfacesNonZeroExitCodes(): void
    {
        FakeCli::scenario([
            'prompt' => [
                'stdout' => '',
                'stderr' => 'fatal: provider unavailable',
                'exit' => 2,
            ],
        ]);

        try {
            $this->client->sendMessage('chat_1', 'Hello');
            self::fail('Expected a CliException.');
        } catch (CliException $exception) {
            self::assertSame(2, $exception->status());
            self::assertSame(2, $exception->exitCode());
            self::assertStringContainsString('provider unavailable', $exception->getMessage());
            self::assertSame('fatal: provider unavailable', $exception->stderr());
        }
    }

    public function testSendMessageRejectsMalformedStreamOutput(): void
    {
        FakeCli::scenario([
            'prompt' => ['stdout' => 'not json'],
        ]);

        try {
            $this->client->sendMessage('chat_1', 'Hello');
            self::fail('Expected a CliException.');
        } catch (CliException $exception) {
            self::assertSame('invalid_output', $exception->errorCode());
        }
    }

    public function testSendMessageFailsWhenDoneEventIsNotOk(): void
    {
        FakeCli::scenario([
            'prompt' => [
                'stdout_lines' => [
                    self::event([
                        'type' => 'done',
                        'ok' => false,
                        'cancelled' => false,
                        'chat' => 'chat_1',
                        'error' => 'Tool failed.',
                    ]),
                ],
            ],
        ]);

        try {
            $this->client->sendMessage('chat_1', 'Hello');
            self::fail('Expected a CliException.');
        } catch (CliException $exception) {
            self::assertSame('Tool failed.', $exception->getMessage());
            self::assertSame('run_failed', $exception->errorCode());
        }
    }

    public function testStreamMessageInvokesCallbackInOrder(): void
    {
        FakeCli::scenario([
            'prompt' => [
                'stdout_lines' => [
                    self::event(['type' => 'message_delta', 'sequence' => 0, 'text' => 'Hel']),
                    self::event(['type' => 'message_delta', 'sequence' => 1, 'text' => 'lo']),
                    self::event([
                        'type' => 'done',
                        'sequence' => 2,
                        'ok' => true,
                        'cancelled' => false,
                        'chat' => 'chat_1',
                    ]),
                ],
            ],
        ]);

        $events = [];

        $this->client->streamMessage(
            'chat_1',
            'Hello',
            static function (StreamEvent $event) use (&$events): void {
                $events[] = $event;
            },
        );

        self::assertSame(['message_delta', 'message_delta', 'done'], array_map(
            static fn (StreamEvent $event): string => $event->type,
            $events,
        ));
        self::assertSame('lo', $events[1]->data['text']);
        self::assertSame(['--prompt', 'Hello', '--chat', 'chat_1', '--json'], FakeCli::lastArgs());
    }

    public function testStreamMessageSurfacesErrorEvents(): void
    {
        FakeCli::scenario([
            'prompt' => [
                'stdout_lines' => [
                    self::event(['type' => 'error', 'message' => 'Provider failed.']),
                ],
            ],
        ]);

        $events = [];

        try {
            $this->client->streamMessage(
                'chat_1',
                'Hello',
                static function (StreamEvent $event) use (&$events): void {
                    $events[] = $event;
                },
            );
            self::fail('Expected a CliException.');
        } catch (CliException $exception) {
            self::assertSame('Provider failed.', $exception->getMessage());
        }

        self::assertCount(1, $events);
        self::assertTrue($events[0]->isError());
    }

    public function testCheckUpdateParsesPayload(): void
    {
        FakeCli::scenario([
            'check-update' => [
                'stdout' => json_encode([
                    'type' => 'update_check',
                    'available' => true,
                    'frontend' => 'bee-cli',
                    'name' => 'CLI',
                    'current_version' => '0.5.0',
                    'latest_version' => '0.6.0',
                    'current_agent_version' => '0.2.0',
                    'latest_agent_version' => '0.2.0',
                    'download_url' => 'https://codewithbee.com/dist/linux/CLI/bee-cli',
                ], JSON_THROW_ON_ERROR),
            ],
        ]);

        $info = $this->client->checkUpdate();

        self::assertTrue($info->available);
        self::assertSame('bee-cli', $info->frontend);
        self::assertSame('0.5.0', $info->currentVersion);
        self::assertSame('0.6.0', $info->latestVersion);
        self::assertSame(
            'https://codewithbee.com/dist/linux/CLI/bee-cli',
            $info->downloadUrl,
        );
        self::assertSame(['--check-update', '--json'], FakeCli::lastArgs());
    }

    public function testCheckUpdateFallsBackToVersionCommandForInstalledVersions(): void
    {
        FakeCli::scenario([
            'check-update' => [
                'stdout' => '{"type":"update_check","frontend":"bee-cli","latest_version":"0.6.0","latest_agent_version":"0.3.0"}',
            ],
            'version' => ['stdout' => "bee-cli 0.5.0 (agent 0.2.0)\n"],
        ]);

        $info = $this->client->checkUpdate();
        $calls = FakeCli::calls();

        self::assertSame('0.5.0', $info->currentVersion);
        self::assertSame('0.2.0', $info->currentAgentVersion);
        self::assertTrue($info->available);
        self::assertCount(2, $calls);
        self::assertSame(['--check-update', '--json'], $calls[0]['args']);
        self::assertSame(['--version'], $calls[1]['args']);
    }

    public function testUpdateReportsProgressAndResult(): void
    {
        FakeCli::scenario([
            'update' => [
                'stdout_lines' => [
                    '{"type":"update_progress","phase":"downloading","received":10,"total":100}',
                    '{"type":"update_progress","phase":"installing","received":100,"total":100}',
                    '{"type":"update","updated":true,"restart_required":false,"version":"0.6.0","message":""}',
                ],
            ],
        ]);

        $progress = [];

        $result = $this->client->update(
            static function ($item) use (&$progress): void {
                $progress[] = $item;
            },
        );

        self::assertTrue($result->updated);
        self::assertFalse($result->restartRequired);
        self::assertSame('0.6.0', $result->version);
        self::assertNull($result->message);
        self::assertCount(2, $progress);
        self::assertSame('downloading', $progress[0]->phase);
        self::assertSame(10, $progress[0]->received);
        self::assertSame('installing', $progress[1]->phase);
        self::assertSame(['--update', '--json'], FakeCli::lastArgs());
    }

    public function testUpdateFailureIsACliException(): void
    {
        FakeCli::scenario([
            'update' => [
                'stdout' => '{"type":"error","message":"Download failed."}',
                'exit' => 1,
            ],
        ]);

        try {
            $this->client->update();
            self::fail('Expected a CliException.');
        } catch (CliException $exception) {
            self::assertSame(1, $exception->status());
            self::assertSame('Download failed.', $exception->getMessage());
        }
    }

    public function testCliTimeoutIsReported(): void
    {
        FakeCli::scenario([
            'version' => [
                'stdout' => "bee-cli 0.5.0 (agent 0.2.0)\n",
                'delay_ms' => 1000,
            ],
        ]);

        $transport = new CliTransport(FakeCli::command(), 0.15);

        try {
            $transport->version();
            self::fail('Expected a CliException.');
        } catch (CliException $exception) {
            self::assertSame(124, $exception->status());
            self::assertSame('timeout', $exception->errorCode());
        }
    }

    public function testListPromptsParsesCliShape(): void
    {
        FakeCli::scenario([
            'list-prompts' => [
                'stdout' => json_encode([
                    'type' => 'prompts',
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
                ], JSON_THROW_ON_ERROR),
            ],
        ]);

        $prompts = $this->client->listPrompts();

        self::assertCount(2, $prompts);
        self::assertSame('system', $prompts[0]->key);
        self::assertSame('System prompt', $prompts[0]->label);
        self::assertTrue($prompts[0]->isProtected);
        self::assertTrue($prompts[0]->builtin);
        self::assertSame('2026-12-18T00:00:00.000Z', $prompts[0]->updatedAt);
        self::assertSame('reviewer', $prompts[1]->key);
        self::assertFalse($prompts[1]->isProtected);
        self::assertFalse($prompts[1]->builtin);
        self::assertSame(['--list-prompts', '--json'], FakeCli::lastArgs());
    }

    public function testGetPromptParsesCliShape(): void
    {
        FakeCli::scenario([
            'get-prompt' => [
                'stdout' => json_encode([
                    'type' => 'prompt',
                    'key' => 'system',
                    'label' => 'System prompt',
                    'prompt' => 'You are Bee.',
                    'is_protected' => true,
                    'builtin' => true,
                    'updated_at' => '2026-12-18T00:00:00.000Z',
                ], JSON_THROW_ON_ERROR),
            ],
        ]);

        $prompt = $this->client->getPrompt('system');

        self::assertSame('system', $prompt->key);
        self::assertSame('System prompt', $prompt->label);
        self::assertSame('You are Bee.', $prompt->prompt);
        self::assertTrue($prompt->isProtected);
        self::assertTrue($prompt->builtin);
        self::assertSame('2026-12-18T00:00:00.000Z', $prompt->updatedAt);
        self::assertSame(['--get-prompt', 'system', '--json'], FakeCli::lastArgs());
    }

    public function testCreatePromptPassesPromptTextAndLabel(): void
    {
        FakeCli::scenario([
            'create-prompt' => [
                'stdout' => json_encode([
                    'type' => 'prompt',
                    'key' => 'reviewer',
                    'label' => 'Reviewer',
                    'prompt' => 'Review every change.',
                    'is_protected' => false,
                    'builtin' => false,
                    'updated_at' => '2026-12-18T00:00:00.000Z',
                ], JSON_THROW_ON_ERROR),
            ],
        ]);

        $prompt = $this->client->createPrompt('reviewer', 'Review every change.', 'Reviewer');

        self::assertSame('reviewer', $prompt->key);
        self::assertSame('Reviewer', $prompt->label);
        self::assertSame('Review every change.', $prompt->prompt);
        self::assertFalse($prompt->isProtected);
        self::assertFalse($prompt->builtin);
        self::assertSame([
            '--create-prompt',
            'reviewer',
            '--prompt-text',
            'Review every change.',
            '--prompt-label',
            'Reviewer',
            '--json',
        ], FakeCli::lastArgs());
    }

    public function testCreatePromptOmitsEmptyLabel(): void
    {
        FakeCli::scenario([
            'create-prompt' => [
                'stdout' => '{"type":"prompt","key":"reviewer","label":"","prompt":"Review every change.","is_protected":false,"builtin":false,"updated_at":"2026-12-18T00:00:00.000Z"}',
            ],
        ]);

        $this->client->createPrompt('reviewer', 'Review every change.');

        self::assertSame([
            '--create-prompt',
            'reviewer',
            '--prompt-text',
            'Review every change.',
            '--json',
        ], FakeCli::lastArgs());
    }

    public function testUpdatePromptPassesPromptTextAndLabel(): void
    {
        FakeCli::scenario([
            'update-prompt' => [
                'stdout' => json_encode([
                    'type' => 'prompt',
                    'key' => 'reviewer',
                    'label' => 'Updated label',
                    'prompt' => 'Updated body.',
                    'is_protected' => false,
                    'builtin' => false,
                    'updated_at' => '2026-12-18T00:00:00.000Z',
                ], JSON_THROW_ON_ERROR),
            ],
        ]);

        $prompt = $this->client->updatePrompt('reviewer', 'Updated body.', 'Updated label');

        self::assertSame('reviewer', $prompt->key);
        self::assertSame('Updated label', $prompt->label);
        self::assertSame('Updated body.', $prompt->prompt);
        self::assertSame([
            '--update-prompt',
            'reviewer',
            '--prompt-text',
            'Updated body.',
            '--prompt-label',
            'Updated label',
            '--json',
        ], FakeCli::lastArgs());
    }

    public function testUpdatePromptOmitsEmptyLabel(): void
    {
        FakeCli::scenario([
            'update-prompt' => [
                'stdout' => '{"type":"prompt","key":"reviewer","label":"","prompt":"Updated body.","is_protected":false,"builtin":false,"updated_at":"2026-12-18T00:00:00.000Z"}',
            ],
        ]);

        $this->client->updatePrompt('reviewer', 'Updated body.');

        self::assertSame([
            '--update-prompt',
            'reviewer',
            '--prompt-text',
            'Updated body.',
            '--json',
        ], FakeCli::lastArgs());
    }

    public function testDeletePromptPassesKey(): void
    {
        FakeCli::scenario([
            'delete-prompt' => [
                'stdout' => '{"type":"prompt_deleted","key":"reviewer"}',
            ],
        ]);

        $this->client->deletePrompt('reviewer');

        self::assertSame(['--delete-prompt', 'reviewer', '--json'], FakeCli::lastArgs());
    }

    public function testProtectedPromptWriteFailureIsACliException(): void
    {
        FakeCli::scenario([
            'update-prompt' => [
                'stdout' => '{"type":"error","code":"prompt_protected","message":"Protected prompts are read-only."}',
                'exit' => 1,
            ],
        ]);

        try {
            $this->client->updatePrompt('system', 'Hacked.');
            self::fail('Expected a CliException.');
        } catch (CliException $exception) {
            self::assertSame(1, $exception->status());
            self::assertSame(1, $exception->exitCode());
            self::assertSame('prompt_protected', $exception->errorCode());
            self::assertSame('Protected prompts are read-only.', $exception->getMessage());
            self::assertContains('--update-prompt', $exception->command);
        }
    }

    /**
     * @param array<string, mixed> $fields
     */
    private static function event(array $fields): string
    {
        return json_encode(array_merge([
            'protocol' => 'bee.stream',
            'version' => 1,
            'sequence' => 0,
            'conversation' => 'chat_1',
            'workspace' => 'demo',
            'timestamp' => '2026-12-05T00:00:00.000Z',
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
        ], $fields), JSON_THROW_ON_ERROR);
    }
}
