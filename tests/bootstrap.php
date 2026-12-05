<?php

declare(strict_types=1);

use CodingWithBee\Bee\Tests\Support\TestServer;

require dirname(__DIR__) . '/vendor/autoload.php';

TestServer::start();

register_shutdown_function(static function (): void {
    TestServer::stop();
});
