<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Seopul\LaravelSdk\Tests\TestCase;

class GuestPostControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_detail_renders_seo_tags_and_verbatim_body(): void
    {
        $bodyHtml = '<p>This is a <strong>live guest post</strong> with a <a href="https://example.com" rel="dofollow">backlink</a>.</p>';

        Http::fake([
            'https://mock.seopul.test/api/v1/public/guest-post/json*' => Http::response([
                'site' => [
                    'site_title' => 'Publisher Site',
                    'description' => 'Site Desc',
                    'lang_code' => 'en',
                ],
                'mode' => 'detail',
                'content' => [
                    'id' => '42',
                    'title' => 'SEO Guide & "Best" Practices',
                    'description' => 'Meta description with "quotes" & tags',
                    'body' => $bodyHtml,
                    'image_url' => 'https://cdn.example.com/img.png',
                    'created_at' => '2026-12-07 10:00',
                    'slug' => 'seo-guide',
                ],
                'related' => [
                    [
                        'title' => 'Related <Article>',
                        'description' => 'Short summary',
                        'slug' => 'related-article',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->get('/gposts/seo-guide');

        $response->assertStatus(200);
        self::assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));

        $html = (string) $response->getContent();
        self::assertStringContainsString('<title>SEO Guide &amp; &quot;Best&quot; Practices</title>', $html);
        self::assertStringContainsString('<h1>SEO Guide &amp; &quot;Best&quot; Practices</h1>', $html);
        self::assertStringContainsString('<meta name="description" content="Meta description with &quot;quotes&quot; &amp; tags">', $html);
        self::assertStringContainsString($bodyHtml, $html);
        self::assertStringContainsString('Related &lt;Article&gt;', $html);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return str_starts_with($request->url(), 'https://mock.seopul.test/api/v1/public/guest-post/json')
                && $request['domain_key'] === 'test-secret-domain-key-123'
                && $request['slug'] === 'seo-guide';
        });
    }

    public function test_sample_mode_with_null_body_renders_200_without_errors(): void
    {
        Http::fake([
            'https://mock.seopul.test/api/v1/public/guest-post/json*' => Http::response([
                'site' => [
                    'site_title' => 'Publisher Site',
                    'description' => 'Sample Desc',
                    'lang_code' => 'en',
                    'domain_url' => 'publisher.example.com',
                ],
                'mode' => 'sample',
                'content' => [
                    'title' => 'Welcome to Your Guest Post Platform',
                    'description' => 'Sample Desc',
                    'body' => null,
                ],
            ], 200),
        ]);

        $response = $this->get('/gposts/domain-preview-id');

        $response->assertStatus(200);
        $html = (string) $response->getContent();
        self::assertStringContainsString('<h1>Welcome to Your Guest Post Platform</h1>', $html);
        self::assertStringContainsString('Connection verified', $html);
        self::assertStringContainsString('publisher.example.com', $html);
    }

    public function test_list_validates_query_params_and_escapes_keyword_xss(): void
    {
        Http::fake([
            'https://mock.seopul.test/api/v1/public/guest-post/json*' => Http::response([
                'site' => [
                    'site_title' => 'Publisher Blog',
                    'description' => 'All guest posts',
                    'lang_code' => 'en',
                ],
                'mode' => 'list',
                'items' => [
                    [
                        'title' => 'First Post',
                        'description' => 'Summary one',
                        'slug' => 'first-post',
                        'created_at' => '2026-12-07',
                    ],
                ],
                'pagination' => [
                    'current_page' => 1,
                    'total_pages' => 2,
                ],
                'filters' => [
                    'order_type' => 'desc',
                    'keyword' => '',
                ],
            ], 200),
        ]);

        $xssPayload = '"><script>alert(1)</script>';
        $response = $this->get('/gposts?page=-5&order_type=INVALID&keyword=' . urlencode($xssPayload));

        $response->assertStatus(200);
        $html = (string) $response->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('First Post', $html);

        Http::assertSent(function (HttpClientRequest $request) use ($xssPayload): bool {
            return (int) $request['page'] === 1
                && !isset($request['order_type'])
                && $request['keyword'] === $xssPayload;
        });
    }

    public function test_200_responses_are_cached_and_404_or_5xx_are_never_cached(): void
    {
        Http::fake([
            'https://mock.seopul.test/api/v1/public/guest-post/json*' => Http::sequence()
                ->push([
                    'site' => ['site_title' => 'Site'],
                    'mode' => 'detail',
                    'content' => ['title' => 'Cached Title', 'description' => '', 'body' => '<p>Body</p>'],
                ], 200)
                ->push(['error_code' => 'GP-0404'], 404)
                ->push(['error_code' => 'GP-0404'], 404)
                ->push(['error' => 'Internal error'], 500)
                ->push(['error' => 'Internal error'], 500),
        ]);

        $this->get('/gposts/cached-post')->assertStatus(200);
        $this->get('/gposts/cached-post')->assertStatus(200);
        Http::assertSentCount(1);

        $this->get('/gposts/missing-post')->assertStatus(404);
        $this->get('/gposts/missing-post')->assertStatus(404);
        Http::assertSentCount(3);

        $this->get('/gposts/error-post')->assertStatus(502);
        $this->get('/gposts/error-post')->assertStatus(502);
        Http::assertSentCount(5);
    }

    public function test_cache_ttl_zero_disables_caching(): void
    {
        config()->set('seopul.cache_ttl', 0);
        $this->app->forgetInstance(\Seopul\LaravelSdk\Client\SeopulClient::class);

        Http::fake([
            'https://mock.seopul.test/api/v1/public/guest-post/json*' => Http::response([
                'site' => ['site_title' => 'Site'],
                'mode' => 'detail',
                'content' => ['title' => 'Uncached Title', 'description' => '', 'body' => '<p>Fresh</p>'],
            ], 200),
        ]);

        $this->get('/gposts/uncached-post')->assertStatus(200);
        $this->get('/gposts/uncached-post')->assertStatus(200);

        Http::assertSentCount(2);
    }

    public function test_upstream_errors_and_timeouts_are_sanitized(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('cURL error 28: Operation timed out for https://mock.seopul.test?domain_key=test-secret-domain-key-123');
        });

        $response = $this->get('/gposts/slow-post');

        $response->assertStatus(503);
        $body = (string) $response->getContent();
        self::assertStringNotContainsString('test-secret-domain-key-123', $body);
        self::assertStringNotContainsString('mock.seopul.test', $body);
        self::assertStringNotContainsString('cURL error', $body);
    }

    public function test_sibling_prefix_and_host_routes_are_untouched(): void
    {
        Route::get('/gposts-other', static fn () => response('host-sibling', 200));
        Route::get('/about', static fn () => response('host-about', 200));

        Http::fake();

        $this->get('/gposts-other')->assertStatus(200)->assertSee('host-sibling');
        $this->get('/about')->assertStatus(200)->assertSee('host-about');
        $this->get('/gposts/_seopul')->assertStatus(404);

        Http::assertNothingSent();
    }
}
