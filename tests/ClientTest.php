<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Tests;

use CodingWithBee\Bee\Client;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    public function testDefaultBackendIsTheCli(): void
    {
        $client = new Client();

        self::assertSame('cli', $client->backend());
    }

    public function testBackendsCanBeSwitchedFluently(): void
    {
        $client = new Client();

        self::assertSame($client, $client->useApi('http://127.0.0.1:8787'));
        self::assertSame('api', $client->backend());

        self::assertSame($client, $client->useCli('bee-cli'));
        self::assertSame('cli', $client->backend());
    }

    public function testEmptyCliCommandIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Client())->useCli('  ');
    }

    public function testInvalidApiBaseUrlIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Client())->useApi('not a url');
    }

    public function testNonHttpApiBaseUrlIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Client())->useApi('ftp://127.0.0.1:8787');
    }

    public function testSdkVersionMatchesPackageMetadata(): void
    {
        self::assertSame('0.3.0', Client::VERSION);
    }
}
