<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Tests;

use CodingWithBee\Bee\Dto\ConversationImportResult;
use CodingWithBee\Bee\Dto\UsageSummary;
use CodingWithBee\Bee\Tests\Support\FakeCli;
use CodingWithBee\Bee\Tests\Support\TestServer;

final class UsageImportCompactionTest extends ApiTestCase
{
    public function testUsageReturnsTotalsAndDays(): void
    {
        $usage = $this->client->usage();

        self::assertSame(150, $usage->tokens);
        self::assertSame(100, $usage->inputTokens);
        self::assertSame(50, $usage->outputTokens);
        self::assertSame(2, $usage->cachedInputTokens);
        self::assertSame(['fake/fake-model'], $usage->models);
        self::assertCount(1, $usage->days);
        self::assertSame('2026-12-18', $usage->days[0]->date);
        self::assertSame(100, $usage->days[0]->models['fake/fake-model']->inputTokens);
        self::assertSame('/v1/usage', TestServer::lastRequest()['path']);
    }

    public function testImportReadsBase64Content(): void
    {
        $result = $this->client->importConversation('chat_1', '{"messages":[]}', 'opencode');

        self::assertInstanceOf(ConversationImportResult::class, $result);
        self::assertSame('chat_1', $result->chatId);
        self::assertSame(2, $result->imported);
        $request = TestServer::lastRequest();
        self::assertSame('/v1/chats/chat_1/import', $request['path']);
        self::assertSame('opencode', $request['body']['format']);
        self::assertSame('{"messages":[]}', base64_decode((string) $request['body']['content_base64'], true));
    }

    public function testCompactionModelSetAndReset(): void
    {
        $model = $this->client->setCompactionModel('deepseek', 'deepseek-flash');

        self::assertSame('deepseek', $model->provider);
        self::assertSame('deepseek-flash', $model->model);
        $request = TestServer::lastRequest();
        self::assertSame('PUT', $request['method']);
        self::assertSame('/v1/settings/compaction-model', $request['path']);
        self::assertSame(['provider' => 'deepseek', 'model' => 'deepseek-flash'], $request['body']);

        $reset = $this->client->resetCompactionModel();
        self::assertSame('', $reset->provider);
        self::assertSame('DELETE', TestServer::lastRequest()['method']);
    }
}

final class UsageImportCompactionCliTest extends CliTestCase
{
    public function testUsageRunsJsonCommand(): void
    {
        FakeCli::scenario([
            'usage' => ['stdout' => '{"type":"usage","tokens":150,"cost":0.01,"input_tokens":100,"output_tokens":50,"cached_input_tokens":2,"models":[],"days":[]}'],
        ]);

        $usage = $this->client->usage();

        self::assertInstanceOf(UsageSummary::class, $usage);
        self::assertSame(100, $usage->inputTokens);
        self::assertSame(['--usage', '--json'], FakeCli::lastArgs());
    }

    public function testImportUsesTemporaryFileAndChatFlag(): void
    {
        FakeCli::scenario([
            'import-conversation' => [
                'stdout' => '{"type":"conversation_imported","chat_id":"chat_1","format":"auto","imported":2,"skipped":1}',
            ],
        ]);

        $result = $this->client->importConversation('chat_1', '{}');

        self::assertSame(2, $result->imported);
        $args = FakeCli::lastArgs();
        self::assertSame('--import-conversation', $args[0]);
        self::assertArrayHasKey(1, $args);
        self::assertFileDoesNotExist($args[1]);
        self::assertContains('--chat', $args);
        self::assertSame('chat_1', $args[array_search('--chat', $args, true) + 1]);
        self::assertSame('--json', $args[count($args) - 1]);
    }

    public function testCompactionModelSetAndResetUseCliFlags(): void
    {
        FakeCli::scenario([
            'set-compaction-model' => [
                'stdout' => '{"type":"compaction_model_updated","provider":"deepseek","model":"deepseek-flash"}',
            ],
            'reset-compaction-model' => [
                'stdout' => '{"type":"compaction_model_reset","provider":"","model":""}',
            ],
        ]);

        self::assertSame(
            'deepseek-flash',
            $this->client->setCompactionModel('deepseek', 'deepseek-flash')->model,
        );
        self::assertSame(
            ['--set-compaction-model', 'deepseek:deepseek-flash', '--json'],
            FakeCli::lastArgs(),
        );
        self::assertSame('', $this->client->resetCompactionModel()->provider);
        self::assertSame(['--reset-compaction-model', '--json'], FakeCli::lastArgs());
    }
}
