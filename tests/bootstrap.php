<?php
// PHPUnit start-up. Any PHP deprecation, notice or warning fails the run (see phpunit.xml), so code
// that PHP 8.5 deprecates is caught here rather than on the live server.
declare(strict_types=1);

error_reporting(E_ALL);
require __DIR__ . '/../server/bootstrap.php';
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/support/TestDb.php';
require __DIR__ . '/support/FakeTransport.php';
require __DIR__ . '/support/FakeGateway.php';
require __DIR__ . '/support/TestConfig.php';
require __DIR__ . '/support/IntegrationTestCase.php';
