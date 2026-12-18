<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Tests;

use Orchestra\Testbench\TestCase as OrchestraTestCase;
use Seopul\LaravelSdk\SeopulGuestPostServiceProvider;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            SeopulGuestPostServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('seopul.domain_key', 'test-secret-domain-key-123');
        $app['config']->set('seopul.prefix_path', '/gposts');
        $app['config']->set('seopul.api_base_url', 'https://mock.seopul.test');
        $app['config']->set('seopul.cache_ttl', 300);
        $app['config']->set('seopul.connect_timeout', 3);
        $app['config']->set('seopul.timeout', 8);
        $app['config']->set('seopul.textlink_base_url', '');
        $app['config']->set('seopul.textlink_cache_ttl', 900);
        $app['config']->set('seopul.textlink_connect_timeout', 1.5);
        $app['config']->set('seopul.textlink_timeout', 3.0);
        $app['config']->set('seopul.webhook_token', '');
    }
}
