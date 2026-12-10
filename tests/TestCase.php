<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $config = $app['config'];
        $connection = $config->get('database.connections.mysql');

        // Failsafe to prevent wiping out the application database
        if (
            $config->get('database.default') !== 'mysql'
            || $connection['host'] !== '127.0.0.1'
            || (string) $connection['port'] !== '3307'
            || $connection['database'] !== 'ship_label_test'
            || ! empty($connection['url'])
            || ! empty($connection['unix_socket'])
        ) {
            throw new RuntimeException('Feature tests require the dedicated Compose mysql-test database. Clear cached configuration before running tests.');
        }

        return $app;
    }
}
