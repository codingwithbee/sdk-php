<?php

declare(strict_types=1);

namespace CodingWithBee\Bee\Tests;

use CodingWithBee\Bee\Client;
use CodingWithBee\Bee\Tests\Support\FakeCli;
use PHPUnit\Framework\TestCase;

abstract class CliTestCase extends TestCase
{
    protected Client $client;

    protected function setUp(): void
    {
        FakeCli::reset();
        $this->client = (new Client())->useCli(FakeCli::command());
    }

    protected function tearDown(): void
    {
        FakeCli::reset();
    }
}
