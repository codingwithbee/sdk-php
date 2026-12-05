<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Tests;

use CodingWithBee\Bee\Client;
use CodingWithBee\Bee\Tests\Support\TestServer;
use PHPUnit\Framework\TestCase;

abstract class ApiTestCase extends TestCase
{
    protected Client $client;

    protected function setUp(): void
    {
        TestServer::reset();
        $this->client = (new Client())->useApi(TestServer::baseUrl());
    }

    protected function tearDown(): void
    {
        TestServer::reset();
    }
}
