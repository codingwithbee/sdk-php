<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Tests;

use CodingWithBee\Bee\Client;
use CodingWithBee\Bee\Dto\MessageOptions;
use CodingWithBee\Bee\Dto\StreamEvent;
use CodingWithBee\Bee\Exception\ApiException;
use CodingWithBee\Bee\Tests\Support\TestServer;

final class ApiClientTest extends ApiTestCase
{
    public function testVersionUsesV1VersionEndpoint(): void
    {
        $info = $this->client->version();

        self::assertSame('api', $info->backend);
        self::assertSame('bee-api', $info->frontend);
        self::assertSame('0.1.0', $info->version);
        self::assertSame('0.2.0', $info->agentVersion);

        $request = TestServer::lastRequest();
        self::assertSame('GET', $request['method']);
        self::assertSame('/v1/version', $request['path']);
    }

    public function testListToolsReturnsSortedNames(): void
    {
        self::assertSame(['read_file', 'write_file'], $this->client->listTools());
        self::assertSame('/v1/tools', TestServer::lastRequest()['path']);
    }

    public function testListWorkspacesParsesWorkspaceDtos(): void
    {
        $workspaces = $this->client->listWorkspaces();

        self::assertCount(1, $workspaces);
        self::assertSame('ws_1', $workspaces[0]->id);
        self::assertSame('demo', $workspaces[0]->name);
        self::assertSame(['/tmp/demo'], $workspaces[0]->directories);
        self::assertSame('/v1/workspaces', TestServer::lastRequest()['path']);
    }

    public function testCreateWorkspacePostsNameAndDirectories(): void
    {
        $workspace = $this->client->createWorkspace('demo ws', ['/tmp/a', '/tmp/b']);
        $request = TestServer::lastRequest();

        self::assertSame('POST', $request['method']);
        self::assertSame('/v1/workspaces', $request['path']);
        self::assertSame([
            'name' => 'demo ws',
            'path' => '/tmp/a',
            'directories' => ['/tmp/b'],
        ], $request['body']);
        self::assertSame('ws_new', $workspace->id);
        self::assertSame('demo ws', $workspace->name);
        self::assertSame(['/tmp/a', '/tmp/b'], $workspace->directories);
    }

    public function testCreateWorkspaceWithOnlyAPrimaryDirectorySendsNoExtras(): void
    {
        $this->client->createWorkspace('solo', ['/tmp/solo']);

        self::assertSame([
            'name' => 'solo',
            'path' => '/tmp/solo',
            'directories' => [],
        ], TestServer::lastRequest()['body']);
    }

    public function testDeleteWorkspaceUsesEncodedPath(): void
    {
        $this->client->deleteWorkspace('demo ws');

        $request = TestServer::lastRequest();
        self::assertSame('DELETE', $request['method']);
        self::assertSame('/v1/workspaces/demo%20ws', $request['path']);
    }

    public function testListChatsUsesWorkspaceChatsEndpoint(): void
    {
        $chats = $this->client->listChats('demo ws');
        $request = TestServer::lastRequest();

        self::assertSame('/v1/chats', $request['path']);
        self::assertSame(['workspace' => 'demo ws'], $request['query']);
        self::assertCount(1, $chats);
        self::assertSame('chat_1', $chats[0]->id);
        self::assertSame('demo ws', $chats[0]->workspaceId);
        self::assertSame('First chat', $chats[0]->title);
    }

    public function testCreateChatPostsWorkspaceIdAndTitle(): void
    {
        $chat = $this->client->createChat('ws_1', 'New chat');
        $request = TestServer::lastRequest();

        self::assertSame('/v1/chats', $request['path']);
        self::assertSame([
            'workspace' => 'ws_1',
            'title' => 'New chat',
        ], $request['body']);
        self::assertSame('chat_new', $chat->id);
        self::assertSame('ws_1', $chat->workspaceId);
        self::assertSame('New chat', $chat->title);
    }

    public function testCreateChatOmitsEmptyTitle(): void
    {
        $this->client->createChat('ws_1');

        self::assertSame(['workspace' => 'ws_1'], TestServer::lastRequest()['body']);
    }

    public function testGetChatReadsChatDetail(): void
    {
        $chat = $this->client->getChat('chat_1');

        self::assertSame('chat_1', $chat->id);
        self::assertSame('ws_1', $chat->workspaceId);
        self::assertSame('First chat', $chat->title);
        self::assertSame('/v1/chats/chat_1', TestServer::lastRequest()['path']);
    }

    public function testDeleteChatUsesDelete(): void
    {
        $this->client->deleteChat('chat 1');

        $request = TestServer::lastRequest();
        self::assertSame('DELETE', $request['method']);
        self::assertSame('/v1/chats/chat%201', $request['path']);
    }

    public function testSendMessageMapsOptionsToRequestBody(): void
    {
        $options = new MessageOptions(
            provider: 'deepseek',
            model: 'deepseek-chat',
            yes: true,
            images: ['/tmp/screen.png'],
        );

        $result = $this->client->sendMessage('chat_1', 'Hello', $options);
        $request = TestServer::lastRequest();

        self::assertSame('/v1/chats/chat_1/messages', $request['path']);
        self::assertSame([
            'text' => 'Hello',
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'auto_approve' => true,
            'images' => [['path' => '/tmp/screen.png']],
        ], $request['body']);
        self::assertSame('chat_1', $result->chatId);
        self::assertSame('Hello from Bee', $result->text);
        self::assertSame([], $result->events);
    }

    public function testSendMessageWithoutOptionsOnlySendsText(): void
    {
        $this->client->sendMessage('chat_1', 'Hello');

        self::assertSame(['text' => 'Hello'], TestServer::lastRequest()['body']);
    }

    public function testStreamMessageEmitsEveryEvent(): void
    {
        $events = [];

        $this->client->streamMessage(
            'chat_1',
            'Hello',
            static function (StreamEvent $event) use (&$events): void {
                $events[] = $event;
            },
        );

        $request = TestServer::lastRequest();
        self::assertSame('/v1/chats/chat_1/messages/stream', $request['path']);
        self::assertSame(['text' => 'Hello'], $request['body']);
        self::assertSame(['message_delta', 'message_delta', 'done'], array_map(
            static fn (StreamEvent $event): string => $event->type,
            $events,
        ));
        self::assertSame('Hel', $events[0]->data['text']);
        self::assertTrue($events[2]->isDone());
        self::assertSame('chat_1', $events[2]->data['conversation']);
    }

    public function testStreamMessageSurfacesInStreamErrors(): void
    {
        TestServer::scenario([
            'stream' => [
                [
                    'protocol' => 'bee.stream',
                    'version' => 1,
                    'type' => 'error',
                    'sequence' => 0,
                    'conversation' => 'chat_1',
                    'workspace' => 'demo',
                    'timestamp' => '2026-12-05T00:00:00.000Z',
                    'provider' => 'deepseek',
                    'model' => 'deepseek-chat',
                    'message' => 'Provider rejected the request.',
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
            self::fail('Expected an ApiException.');
        } catch (ApiException $exception) {
            self::assertSame('stream_error', $exception->errorCode());
            self::assertSame('Provider rejected the request.', $exception->getMessage());
        }

        self::assertCount(1, $events);
        self::assertTrue($events[0]->isError());
    }

    public function testApiErrorExposesStatusCodeAndDetails(): void
    {
        TestServer::scenario([
            'overrides' => [
                'GET /v1/chats/missing' => [
                    'status' => 404,
                    'body' => [
                        'code' => 'chat_not_found',
                        'message' => 'No such chat.',
                        'details' => ['id' => 'missing'],
                    ],
                ],
            ],
        ]);

        try {
            $this->client->getChat('missing');
            self::fail('Expected an ApiException.');
        } catch (ApiException $exception) {
            self::assertSame(404, $exception->status());
            self::assertSame('chat_not_found', $exception->errorCode());
            self::assertSame('No such chat.', $exception->getMessage());
            self::assertSame(['id' => 'missing'], $exception->details());
        }
    }

    public function testInvalidJsonResponseRaisesApiException(): void
    {
        TestServer::scenario([
            'overrides' => [
                'GET /v1/tools' => [
                    'status' => 200,
                    'raw' => '<html>not json</html>',
                ],
            ],
        ]);

        try {
            $this->client->listTools();
            self::fail('Expected an ApiException.');
        } catch (ApiException $exception) {
            self::assertSame(200, $exception->status());
            self::assertSame('invalid_response', $exception->errorCode());
        }
    }

    public function testConnectionErrorsAreWrapped(): void
    {
        $client = (new Client())->useApi('http://127.0.0.1:1');

        try {
            $client->version();
            self::fail('Expected an ApiException.');
        } catch (ApiException $exception) {
            self::assertSame(0, $exception->status());
            self::assertSame('network_error', $exception->errorCode());
        }
    }

    public function testBaseUrlWithV1SuffixIsNotDuplicated(): void
    {
        $client = (new Client())->useApi(TestServer::baseUrl() . '/v1');

        self::assertSame('0.1.0', $client->version()->version);
        self::assertSame('/v1/version', TestServer::lastRequest()['path']);
    }

    public function testCheckUpdateReturnsNormalizedInfo(): void
    {
        $info = $this->client->checkUpdate();

        self::assertTrue($info->available);
        self::assertSame('bee-api', $info->frontend);
        self::assertSame('0.1.0', $info->currentVersion);
        self::assertSame('0.2.0', $info->latestVersion);
        self::assertSame('0.2.0', $info->currentAgentVersion);
        self::assertSame('0.2.0', $info->latestAgentVersion);
        self::assertSame(
            'https://codewithbee.com/dist/linux/API/bee-api',
            $info->downloadUrl,
        );
        self::assertSame('/v1/update', TestServer::lastRequest()['path']);
    }

    public function testCheckUpdateFillsMissingCurrentVersionsFromVersionEndpoint(): void
    {
        TestServer::scenario([
            'update_info' => [
                'available' => true,
                'frontend' => 'bee-api',
                'latest_version' => '0.2.0',
                'latest_agent_version' => '0.2.0',
            ],
        ]);

        $info = $this->client->checkUpdate();
        $requests = TestServer::requests();

        self::assertSame('0.1.0', $info->currentVersion);
        self::assertSame('0.2.0', $info->currentAgentVersion);
        self::assertCount(2, $requests);
        self::assertSame('/v1/update', $requests[0]['path']);
        self::assertSame('/v1/version', $requests[1]['path']);
    }

    public function testUpdateReportsProgressAndResult(): void
    {
        $progress = [];

        $result = $this->client->update(
            static function ($item) use (&$progress): void {
                $progress[] = $item;
            },
        );

        self::assertTrue($result->updated);
        self::assertTrue($result->restartRequired);
        self::assertSame('0.2.0', $result->version);
        self::assertSame('Restart the API.', $result->message);
        self::assertCount(2, $progress);
        self::assertSame('downloading', $progress[0]->phase);
        self::assertSame(50, $progress[0]->received);
        self::assertSame('installing', $progress[1]->phase);
        self::assertSame('/v1/update', TestServer::lastRequest()['path']);
        self::assertSame('POST', TestServer::lastRequest()['method']);
    }

    public function testUpdateFailureIsAnApiException(): void
    {
        TestServer::scenario([
            'overrides' => [
                'POST /v1/update' => [
                    'status' => 500,
                    'body' => ['code' => 'update_failed', 'message' => 'Download failed.'],
                ],
            ],
        ]);

        try {
            $this->client->update();
            self::fail('Expected an ApiException.');
        } catch (ApiException $exception) {
            self::assertSame(500, $exception->status());
            self::assertSame('update_failed', $exception->errorCode());
        }
    }

    public function testListPromptsParsesSummaries(): void
    {
        $prompts = $this->client->listPrompts();
        $request = TestServer::lastRequest();

        self::assertSame('GET', $request['method']);
        self::assertSame('/v1/prompts', $request['path']);
        self::assertCount(2, $prompts);
        self::assertSame('system', $prompts[0]->key);
        self::assertSame('System prompt', $prompts[0]->label);
        self::assertTrue($prompts[0]->isProtected);
        self::assertTrue($prompts[0]->builtin);
        self::assertSame('2026-12-18T00:00:00.000Z', $prompts[0]->updatedAt);
        self::assertSame('reviewer', $prompts[1]->key);
        self::assertSame('Reviewer', $prompts[1]->label);
        self::assertFalse($prompts[1]->isProtected);
        self::assertFalse($prompts[1]->builtin);
    }

    public function testGetPromptEncodesKeyAndReturnsFullProtectedPrompt(): void
    {
        TestServer::scenario([
            'get_prompt' => [
                'key' => 'my key',
                'label' => 'Custom',
                'prompt' => 'Review every change.',
                'is_protected' => true,
                'builtin' => true,
                'updated_at' => '2026-12-18T00:00:00.000Z',
            ],
        ]);

        $prompt = $this->client->getPrompt('my key');
        $request = TestServer::lastRequest();

        self::assertSame('GET', $request['method']);
        self::assertSame('/v1/prompts/my%20key', $request['path']);
        self::assertSame('my key', $prompt->key);
        self::assertSame('Custom', $prompt->label);
        self::assertSame('Review every change.', $prompt->prompt);
        self::assertTrue($prompt->isProtected);
        self::assertTrue($prompt->builtin);
        self::assertSame('2026-12-18T00:00:00.000Z', $prompt->updatedAt);
    }

    public function testCreatePromptPostsKeyPromptAndLabelAndAccepts201Response(): void
    {
        $prompt = $this->client->createPrompt('reviewer', 'Review every change.', 'Reviewer');
        $request = TestServer::lastRequest();

        self::assertSame('POST', $request['method']);
        self::assertSame('/v1/prompts', $request['path']);
        self::assertSame([
            'key' => 'reviewer',
            'prompt' => 'Review every change.',
            'label' => 'Reviewer',
        ], $request['body']);
        self::assertSame('reviewer', $prompt->key);
        self::assertSame('Reviewer', $prompt->label);
        self::assertSame('Review every change.', $prompt->prompt);
        self::assertFalse($prompt->isProtected);
        self::assertFalse($prompt->builtin);
    }

    public function testCreatePromptOmitsEmptyLabel(): void
    {
        $this->client->createPrompt('reviewer', 'Review every change.');
        $body = TestServer::lastRequest()['body'];

        self::assertSame([
            'key' => 'reviewer',
            'prompt' => 'Review every change.',
        ], $body);
        self::assertArrayNotHasKey('label', $body);
    }

    public function testUpdatePromptPutsPromptAndLabelWithEncodedKey(): void
    {
        $prompt = $this->client->updatePrompt('my key', 'Updated body.', 'Updated label');
        $request = TestServer::lastRequest();

        self::assertSame('PUT', $request['method']);
        self::assertSame('/v1/prompts/my%20key', $request['path']);
        self::assertSame([
            'prompt' => 'Updated body.',
            'label' => 'Updated label',
        ], $request['body']);
        self::assertSame('my key', $prompt->key);
        self::assertSame('Updated label', $prompt->label);
        self::assertSame('Updated body.', $prompt->prompt);
    }

    public function testUpdatePromptOmitsEmptyLabel(): void
    {
        $this->client->updatePrompt('reviewer', 'Updated body.');
        $body = TestServer::lastRequest()['body'];

        self::assertSame(['prompt' => 'Updated body.'], $body);
        self::assertArrayNotHasKey('label', $body);
    }

    public function testDeletePromptUsesEncodedKeyAndHandles204Response(): void
    {
        $this->client->deletePrompt('my key');

        $request = TestServer::lastRequest();
        self::assertSame('DELETE', $request['method']);
        self::assertSame('/v1/prompts/my%20key', $request['path']);
        self::assertCount(1, TestServer::requests());
    }

    public function testProtectedPromptWriteFailureIsAnApiException(): void
    {
        TestServer::scenario([
            'overrides' => [
                'PUT /v1/prompts/system' => [
                    'status' => 403,
                    'body' => [
                        'code' => 'prompt_protected',
                        'message' => 'Protected prompts are read-only.',
                    ],
                ],
            ],
        ]);

        try {
            $this->client->updatePrompt('system', 'Hacked.');
            self::fail('Expected an ApiException.');
        } catch (ApiException $exception) {
            self::assertSame(403, $exception->status());
            self::assertSame('prompt_protected', $exception->errorCode());
            self::assertSame('Protected prompts are read-only.', $exception->getMessage());
        }
    }
}
