<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Tests\Feature;

use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Seopul\LaravelSdk\Client\SeopulClient;
use Seopul\LaravelSdk\Events\SeopulWebhookReceived;
use Seopul\LaravelSdk\Services\TextlinkClient;
use Seopul\LaravelSdk\Tests\TestCase;

class WebhookTest extends TestCase
{
    private const WEBHOOK_TOKEN = '0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function postRawWebhook(
        string $uri,
        string $rawBody,
        ?string $token = self::WEBHOOK_TOKEN,
        array $extraHeaders = []
    ): TestResponse {
        $server = ['CONTENT_TYPE' => 'application/json'];
        foreach ($extraHeaders as $name => $value) {
            $upper = strtoupper(str_replace('-', '_', $name));
            $server[$upper === 'CONTENT_TYPE' ? 'CONTENT_TYPE' : 'HTTP_' . $upper] = $value;
        }
        if ($token !== null) {
            $server['HTTP_X_TOKEN'] = $token;
        }

        return $this->call('POST', $uri, [], [], [], $server, $rawBody);
    }

    private function assertWebhookHeaders(TestResponse $response): void
    {
        $contentType = strtolower((string) $response->headers->get('Content-Type'));
        self::assertStringContainsString('application/json', $contentType);
        self::assertStringContainsString('charset=utf-8', $contentType);
        self::assertStringContainsString('no-store', strtolower((string) $response->headers->get('Cache-Control')));
    }

    public function test_non_post_methods_return_405_with_allow_post(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);
        Http::fake();

        foreach (['/gposts/_seopul/webhook', '/gposts/_seopul/webhook/'] as $uri) {
            foreach (['GET', 'PUT', 'PATCH', 'DELETE'] as $method) {
                $response = $this->call($method, $uri);

                $response->assertStatus(405)
                    ->assertExactJson([
                        'ok' => false,
                        'success' => false,
                        'error' => 'Method Not Allowed',
                    ]);
                $this->assertWebhookHeaders($response);
                self::assertSame('POST', (string) $response->headers->get('Allow'));
            }
        }

        Http::assertNothingSent();
    }

    public function test_missing_webhook_token_config_fails_closed_with_403(): void
    {
        config()->set('seopul.webhook_token', '');
        $response = $this->postRawWebhook('/gposts/_seopul/webhook', '{"type":"gp","action":"create"}', 'any-token');

        $response->assertStatus(403)
            ->assertExactJson([
                'ok' => false,
                'success' => false,
                'error' => 'Webhook not configured',
            ]);
        $this->assertWebhookHeaders($response);

        config()->set('seopul.webhook_token', '   ');
        $whitespaceResponse = $this->postRawWebhook('/gposts/_seopul/webhook', '{"type":"gp","action":"create"}', 'any-token');
        $whitespaceResponse->assertStatus(403);
        $this->assertWebhookHeaders($whitespaceResponse);
    }

    public function test_missing_or_mismatched_x_token_returns_401_without_secret_leak(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);

        $missingResponse = $this->postRawWebhook('/gposts/_seopul/webhook', '{"type":"testing","action":"testing"}', null);
        $missingResponse->assertStatus(401)
            ->assertExactJson([
                'ok' => false,
                'success' => false,
                'error' => 'Unauthorized',
            ]);
        $this->assertWebhookHeaders($missingResponse);
        self::assertStringNotContainsString(self::WEBHOOK_TOKEN, (string) $missingResponse->getContent());
        self::assertStringNotContainsString('test-secret-domain-key-123', (string) $missingResponse->getContent());

        $wrongResponse = $this->postRawWebhook('/gposts/_seopul/webhook', '{"type":"testing","action":"testing"}', 'wrong-token');
        $wrongResponse->assertStatus(401)
            ->assertExactJson([
                'ok' => false,
                'success' => false,
                'error' => 'Unauthorized',
            ]);
        $this->assertWebhookHeaders($wrongResponse);
        self::assertStringNotContainsString(self::WEBHOOK_TOKEN, (string) $wrongResponse->getContent());
    }

    public function test_redirect_http_x_token_server_fallback_authenticates(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);

        $response = $this->call(
            'POST',
            '/gposts/_seopul/webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'REDIRECT_HTTP_X_TOKEN' => self::WEBHOOK_TOKEN,
            ],
            '{"type":"testing","action":"testing"}'
        );

        $response->assertStatus(200)
            ->assertExactJson([
                'ok' => true,
                'success' => true,
                'type' => 'testing',
                'action' => 'testing',
                'scope' => 'none',
                'invalidated' => false,
                'message' => 'Webhook received.',
            ]);
        $this->assertWebhookHeaders($response);
    }

    public function test_payload_exceeding_65536_bytes_returns_413_and_exact_limit_succeeds(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);

        $oversized = str_repeat('a', 65537);
        $oversizedResponse = $this->postRawWebhook('/gposts/_seopul/webhook', $oversized);
        $oversizedResponse->assertStatus(413)
            ->assertExactJson([
                'ok' => false,
                'success' => false,
                'error' => 'Payload too large',
            ]);
        $this->assertWebhookHeaders($oversizedResponse);

        $prefix = '{"type":"testing","action":"testing","pad":"';
        $suffix = '"}';
        $padLen = 65536 - strlen($prefix) - strlen($suffix);
        $exactBody = $prefix . str_repeat('a', $padLen) . $suffix;
        self::assertSame(65536, strlen($exactBody));

        $exactResponse = $this->postRawWebhook('/gposts/_seopul/webhook', $exactBody);
        $exactResponse->assertStatus(200);
        $this->assertWebhookHeaders($exactResponse);
    }

    public function test_invalid_empty_and_non_object_json_payloads_return_400(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);

        foreach (['', '   ', '{broken', '[]', '[1,2,3]', '"string"', '123', 'true', 'null'] as $badBody) {
            $response = $this->postRawWebhook('/gposts/_seopul/webhook', $badBody);
            $response->assertStatus(400)
                ->assertExactJson([
                    'ok' => false,
                    'success' => false,
                    'error' => 'Invalid JSON payload',
                ]);
            $this->assertWebhookHeaders($response);
        }
    }

    public function test_empty_json_object_and_trailing_slash_return_200(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);

        $response = $this->postRawWebhook('/gposts/_seopul/webhook/', '{}');
        $response->assertStatus(200)
            ->assertExactJson([
                'ok' => true,
                'success' => true,
                'type' => '',
                'action' => '',
                'scope' => 'none',
                'invalidated' => false,
                'message' => 'Webhook received.',
            ]);
        $this->assertWebhookHeaders($response);
    }

    public function test_gp_rejected_webhook_selectively_invalidates_gp_cache_only(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);
        Cache::put('host:unrelated:key', 'keep-me', 600);

        Http::fake([
            'https://mock.seopul.test/api/v1/public/guest-post/json*' => Http::sequence()
                ->push([
                    'site' => ['site_title' => 'Publisher Site'],
                    'mode' => 'detail',
                    'content' => ['title' => 'Initial GP Title', 'description' => 'Desc', 'body' => '<p>v1</p>'],
                ], 200)
                ->push([
                    'site' => ['site_title' => 'Publisher Site'],
                    'mode' => 'detail',
                    'content' => ['title' => 'Updated GP Title', 'description' => 'Desc', 'body' => '<p>v2</p>'],
                ], 200),
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::sequence()
                ->push([
                    'data' => ['text_footer' => '<a href="https://v1.example.com">Initial Footer</a>'],
                    'aliases' => [],
                ], 200),
        ]);

        $seopulClient = $this->app->make(SeopulClient::class);
        self::assertSame(1, $seopulClient->getCacheGeneration());

        $this->get('/gposts/post-1')->assertStatus(200)->assertSee('Initial GP Title');
        $this->get('/gposts/post-1')->assertStatus(200)->assertSee('Initial GP Title');

        $textlink = $this->app->make(TextlinkClient::class);
        self::assertSame('<a href="https://v1.example.com">Initial Footer</a>', $textlink->render('footer'));
        Http::assertSentCount(2);

        $payload = json_encode([
            'domain' => 'example.com',
            'type' => 'gp',
            'target_url' => 'https://example.com/gposts/post-1',
            'order_number' => 'ORD1',
            'action' => 'rejected',
            'timestamp' => '2026-12-14 09:00:00',
        ], JSON_THROW_ON_ERROR);

        $response = $this->postRawWebhook('/gposts/_seopul/webhook', $payload);
        $response->assertStatus(200)
            ->assertExactJson([
                'ok' => true,
                'success' => true,
                'type' => 'gp',
                'action' => 'rejected',
                'scope' => 'gp',
                'invalidated' => true,
                'message' => 'Webhook received.',
            ]);
        $this->assertWebhookHeaders($response);

        self::assertSame(2, $seopulClient->getCacheGeneration());
        self::assertSame('keep-me', Cache::get('host:unrelated:key'));
        self::assertSame('<a href="https://v1.example.com">Initial Footer</a>', $textlink->render('footer'));
        Http::assertSentCount(2);

        $this->get('/gposts/post-1')->assertStatus(200)->assertSee('Updated GP Title');
        Http::assertSentCount(3);
    }

    public function test_textlink_create_webhook_clears_fresh_stale_and_backoff_without_touching_gp_cache(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);

        Http::fake([
            'https://mock.seopul.test/api/v1/public/guest-post/json*' => Http::sequence()
                ->push([
                    'site' => ['site_title' => 'Publisher Site'],
                    'mode' => 'detail',
                    'content' => ['title' => 'Cached GP Title', 'description' => 'Desc', 'body' => '<p>v1</p>'],
                ], 200),
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::sequence()
                ->push([
                    'data' => ['text_footer' => '<a href="https://v1.example.com">Initial Footer</a>'],
                    'aliases' => [],
                ], 200)
                ->push('Service Unavailable', 503)
                ->push([
                    'data' => ['text_footer' => '<a href="https://v2.example.com">Updated Footer</a>'],
                    'aliases' => [],
                ], 200),
        ]);

        $this->get('/gposts/post-1')->assertStatus(200)->assertSee('Cached GP Title');

        $textlink = $this->app->make(TextlinkClient::class);
        self::assertSame('<a href="https://v1.example.com">Initial Footer</a>', $textlink->render('footer'));

        $hash = hash('sha256', 'https://mock.seopul.test|test-secret-domain-key-123');
        self::assertTrue(Cache::has('seopul:tl:fresh:' . $hash));
        self::assertTrue(Cache::has('seopul:tl:stale:' . $hash));

        Cache::forget('seopul:tl:fresh:' . $hash);
        self::assertSame('<a href="https://v1.example.com">Initial Footer</a>', $textlink->render('footer'));
        self::assertTrue(Cache::has('seopul:tl:err:' . $hash));
        Http::assertSentCount(3);

        $payload = json_encode([
            'domain' => 'example.com',
            'type' => 'textlink',
            'target_url' => 'example.com',
            'order_number' => 'ORD2',
            'action' => 'create',
            'timestamp' => '2026-12-14 09:00:00',
        ], JSON_THROW_ON_ERROR);

        $response = $this->postRawWebhook('/gposts/_seopul/webhook', $payload);
        $response->assertStatus(200)
            ->assertExactJson([
                'ok' => true,
                'success' => true,
                'type' => 'textlink',
                'action' => 'create',
                'scope' => 'textlink',
                'invalidated' => true,
                'message' => 'Webhook received.',
            ]);
        $this->assertWebhookHeaders($response);

        self::assertFalse(Cache::has('seopul:tl:fresh:' . $hash));
        self::assertFalse(Cache::has('seopul:tl:stale:' . $hash));
        self::assertFalse(Cache::has('seopul:tl:err:' . $hash));

        $this->get('/gposts/post-1')->assertStatus(200)->assertSee('Cached GP Title');
        Http::assertSentCount(3);

        self::assertSame('<a href="https://v2.example.com">Updated Footer</a>', $textlink->render('footer'));
        Http::assertSentCount(4);
    }

    public function test_testing_and_unknown_events_do_not_invalidate_caches(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);

        Http::fake([
            'https://mock.seopul.test/api/v1/public/guest-post/json*' => Http::response([
                'site' => ['site_title' => 'Publisher Site'],
                'mode' => 'detail',
                'content' => ['title' => 'Cached GP Title', 'description' => 'Desc', 'body' => '<p>v1</p>'],
            ], 200),
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::response([
                'data' => ['text_footer' => '<a href="https://v1.example.com">Cached Footer</a>'],
                'aliases' => [],
            ], 200),
        ]);

        $this->get('/gposts/post-1')->assertStatus(200);

        $textlink = $this->app->make(TextlinkClient::class);
        $textlink->render('footer');
        Http::assertSentCount(2);

        $cases = [
            ['{"type":"testing","action":"testing"}', 'testing', 'testing'],
            ['{"type":"gp","action":"testing"}', 'gp', 'testing'],
            ['{"type":"unknown","action":"create"}', 'unknown', 'create'],
            ['{"type":["bad"],"action":123}', '', ''],
        ];

        foreach ($cases as [$body, $expectedType, $expectedAction]) {
            $response = $this->postRawWebhook('/gposts/_seopul/webhook', $body);
            $response->assertStatus(200)
                ->assertExactJson([
                    'ok' => true,
                    'success' => true,
                    'type' => $expectedType,
                    'action' => $expectedAction,
                    'scope' => 'none',
                    'invalidated' => false,
                    'message' => 'Webhook received.',
                ]);
            $this->assertWebhookHeaders($response);
        }

        $this->get('/gposts/post-1')->assertStatus(200);
        self::assertSame('<a href="https://v1.example.com">Cached Footer</a>', $textlink->render('footer'));
        Http::assertSentCount(2);
    }

    public function test_webhook_route_excludes_csrf_middleware(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);

        $route = Route::getRoutes()->getByName('seopul.webhook');
        self::assertNotNull($route);

        $excluded = $route->excludedMiddleware();
        $expectedCsrfClasses = array_values(array_filter([
            'Illuminate\\Foundation\\Http\\Middleware\\VerifyCsrfToken',
            'Illuminate\\Foundation\\Http\\Middleware\\ValidateCsrfToken',
            'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery',
            'App\\Http\\Middleware\\VerifyCsrfToken',
        ], static fn (string $class): bool => class_exists($class)));

        self::assertNotEmpty($expectedCsrfClasses);
        foreach ($expectedCsrfClasses as $csrfClass) {
            self::assertContains($csrfClass, $excluded);
        }

        $router = $this->app->make(Router::class);
        $gathered = $router->gatherRouteMiddleware($route);
        foreach ($expectedCsrfClasses as $csrfClass) {
            self::assertNotContains($csrfClass, $gathered);
        }

        $response = $this->postRawWebhook('/gposts/_seopul/webhook', '{"type":"testing","action":"testing"}');
        $response->assertStatus(200);
    }

    public function test_seopul_webhook_received_event_dispatched_and_throwing_listener_isolated(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);

        Event::fake([SeopulWebhookReceived::class]);

        $payload = json_encode([
            'domain' => 'example.com',
            'type' => ' GP ',
            'action' => ' Rejected_GP_Content ',
            'order_number' => 'ORD99',
        ], JSON_THROW_ON_ERROR);

        $this->postRawWebhook('/gposts/_seopul/webhook', $payload)->assertStatus(200);

        Event::assertDispatched(SeopulWebhookReceived::class, static function (SeopulWebhookReceived $event): bool {
            return $event->type === 'gp'
                && $event->action === 'rejected_gp_content'
                && $event->scope === 'gp'
                && $event->invalidated === true
                && ($event->payload['order_number'] ?? null) === 'ORD99';
        });
    }

    public function test_throwing_event_listener_does_not_break_200_acknowledgement(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);

        Http::fake([
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::sequence()
                ->push([
                    'data' => ['text_footer' => '<a href="https://v1.example.com">v1</a>'],
                    'aliases' => [],
                ], 200)
                ->push([
                    'data' => ['text_footer' => '<a href="https://v2.example.com">v2</a>'],
                    'aliases' => [],
                ], 200),
        ]);

        $textlink = $this->app->make(TextlinkClient::class);
        self::assertSame('<a href="https://v1.example.com">v1</a>', $textlink->render('footer'));

        Event::listen(SeopulWebhookReceived::class, static function (): never {
            throw new RuntimeException('Listener explosion secret-trace');
        });

        $response = $this->postRawWebhook('/gposts/_seopul/webhook', '{"type":"textlink","action":"update"}');

        $response->assertStatus(200)
            ->assertExactJson([
                'ok' => true,
                'success' => true,
                'type' => 'textlink',
                'action' => 'update',
                'scope' => 'textlink',
                'invalidated' => true,
                'message' => 'Webhook received.',
            ]);
        $this->assertWebhookHeaders($response);
        self::assertStringNotContainsString('Listener explosion', (string) $response->getContent());

        self::assertSame('<a href="https://v2.example.com">v2</a>', $textlink->render('footer'));
    }

    public function test_fail_safe_cache_degradation_when_cache_backend_throws(): void
    {
        config()->set('seopul.webhook_token', self::WEBHOOK_TOKEN);

        Http::fake([
            'https://mock.seopul.test/api/v1/public/guest-post/json*' => Http::response([
                'site' => ['site_title' => 'Publisher Site'],
                'mode' => 'detail',
                'content' => ['title' => 'Live GP Title', 'description' => 'Desc', 'body' => '<p>live</p>'],
            ], 200),
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::response([
                'data' => ['text_footer' => '<a href="https://live.example.com">Live Footer</a>'],
                'aliases' => [],
            ], 200),
        ]);

        Cache::swap(new class () {

            public function __call(string $name, array $arguments): never
            {
                throw new RuntimeException('Simulated cache outage');
            }
        });

        try {
            $this->get('/gposts/post-1')->assertStatus(200)->assertSee('Live GP Title');

            $textlink = $this->app->make(TextlinkClient::class);
            self::assertSame('<a href="https://live.example.com">Live Footer</a>', $textlink->render('footer'));

            $this->postRawWebhook('/gposts/_seopul/webhook', '{"type":"gp","action":"create"}')
                ->assertStatus(200)
                ->assertJsonPath('invalidated', true);

            $this->postRawWebhook('/gposts/_seopul/webhook', '{"type":"textlink","action":"create"}')
                ->assertStatus(200)
                ->assertJsonPath('invalidated', true);
        } finally {
            Cache::clearResolvedInstance('cache');
        }
    }
}
