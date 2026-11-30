<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Force test environment variables before the app boots, so they win
     * over any host/container environment (e.g. docker compose env_file).
     */
    protected function refreshApplication()
    {
        $this->forceEnvironment([
            'APP_ENV' => 'testing',
            'APP_KEY' => 'base64:dNOfJcxBb/sKM5F0JAV2swNyDJ+QzciZ5um9OofzviA=',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ]);

        parent::refreshApplication();
    }

    private function forceEnvironment(array $variables): void
    {
        foreach ($variables as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}
