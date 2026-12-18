<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use Seopul\LaravelSdk\Services\TextlinkClient;
use Seopul\LaravelSdk\Tests\TestCase;

class TextlinkTest extends TestCase
{
    private const HEADER_LINK = '<a id="11111111-1111-1111-1111-111111111111" title="Top Partner" target="_blank" rel="dofollow" href="https://partner.example.com/top">Top Partner</a>';
    private const FOOTER_LINK = '<a id="22222222-2222-2222-2222-222222222222" title="Footer Sponsor" target="_blank" rel="sponsored" href="https://sponsor.example.com" data-sponsor="true">Footer Sponsor</a>';
    private const HIDDEN_LINK = '<a id="33333333-3333-3333-3333-333333333333" title="Hidden Link" target="_blank" rel="dofollow" href="https://hidden.example.com">Hidden Link</a>';
    private const BODY_LINK = '<a id="44444444-4444-4444-4444-444444444444" title="Body Link" target="_blank" rel="nofollow" href="https://body.example.com">Body Link</a>';
    private const BREADCRUMB_LINK = '<a id="55555555-5555-5555-5555-555555555555" title="Breadcrumb" target="_blank" rel="dofollow" href="https://crumb.example.com">Breadcrumb</a>';
    private const SIDEBAR_LINK = '<a id="66666666-6666-6666-6666-666666666666" title="Sidebar" target="_blank" rel="dofollow" href="https://sidebar.example.com">Sidebar</a>';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function v2Payload(): array
    {
        return [
            'data' => [
                'text_header' => self::HEADER_LINK . "\r\n",
                'text_footer' => self::FOOTER_LINK . "\r\n",
                'text_hidden' => self::HIDDEN_LINK . "\r\n",
                'text_body' => self::BODY_LINK . "\r\n",
                'text_breadcrumb' => self::BREADCRUMB_LINK . "\r\n",
                'text_sidebar' => self::SIDEBAR_LINK . "\r\n",
            ],
            'aliases' => [
                'text_header' => 'text_header',
                'text_footer' => 'text_footer',
                'text_hidden' => 'text_hidden',
                'text_body' => 'text_body',
                'text_breadcrumb' => 'text_breadcrumb',
                'text_sidebar' => 'text_sidebar',
                'custom_slot' => 'text_sidebar',
            ],
        ];
    }

    public function test_v2_payload_renders_verbatim_attributes_and_uses_default_base_url(): void
    {
        Http::fake([
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::response($this->v2Payload(), 200),
        ]);

        $client = $this->app->make(TextlinkClient::class);
        $footer = $client->render('text_footer');

        self::assertSame(self::FOOTER_LINK . "\r\n", $footer);
        self::assertStringContainsString('id="22222222-2222-2222-2222-222222222222"', $footer);
        self::assertStringContainsString('title="Footer Sponsor"', $footer);
        self::assertStringContainsString('target="_blank"', $footer);
        self::assertStringContainsString('rel="sponsored"', $footer);
        self::assertStringContainsString('href="https://sponsor.example.com"', $footer);
        self::assertStringContainsString('data-sponsor="true"', $footer);

        Http::assertSent(static function (Request $request): bool {
            return $request->url() === 'https://mock.seopul.test/test-secret-domain-key-123.json'
                && $request->hasHeader('Accept', 'application/json');
        });
    }

    public function test_canonical_aliases_and_server_aliases_resolve_correctly(): void
    {
        Http::fake([
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::response($this->v2Payload(), 200),
        ]);

        $client = $this->app->make(TextlinkClient::class);

        self::assertSame(self::HEADER_LINK . "\r\n", $client->render('top'));
        self::assertSame(self::HEADER_LINK . "\r\n", $client->render('header'));
        self::assertSame(self::HEADER_LINK . "\r\n", $client->render('textlink_top'));

        self::assertSame(self::FOOTER_LINK . "\r\n", $client->render('footer'));

        self::assertSame(self::BODY_LINK . "\r\n", $client->render('home'));
        self::assertSame(self::BODY_LINK . "\r\n", $client->render('body'));
        self::assertSame(self::BODY_LINK . "\r\n", $client->render('textlink'));
        self::assertSame(self::BODY_LINK . "\r\n", $client->render('textlink_home'));

        self::assertSame(self::BREADCRUMB_LINK . "\r\n", $client->render('breadcrumb'));
        self::assertSame(self::SIDEBAR_LINK . "\r\n", $client->render('sidebar'));
        self::assertSame(self::SIDEBAR_LINK . "\r\n", $client->render('custom_slot'));

        self::assertSame('', $client->render('nonexistent_position'));
    }

    public function test_text_hidden_and_aliases_wrap_in_hidden_container(): void
    {
        Http::fake([
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::response($this->v2Payload(), 200),
        ]);

        $expected = '<div class="seopul-textlink-hidden" style="position:absolute;left:-9999px;top:0;" aria-hidden="true">'
            . self::HIDDEN_LINK . "\r\n"
            . '</div>';

        $client = $this->app->make(TextlinkClient::class);

        self::assertSame($expected, $client->render('text_hidden'));
        self::assertSame($expected, $client->render('hidden_footer'));
        self::assertSame($expected, $client->render('hidden'));
        self::assertSame($expected, $client->render('textlink_hide'));
    }

    public function test_empty_text_hidden_returns_empty_string_without_wrapper(): void
    {
        Http::fake([
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::response([
                'data' => ['text_hidden' => ''],
                'aliases' => [],
            ], 200),
        ]);

        $client = $this->app->make(TextlinkClient::class);
        self::assertSame('', $client->render('text_hidden'));
    }

    public function test_legacy_domain_keyed_payload_fallback(): void
    {
        Http::fake([
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::response([
                'publisher.example.com' => [
                    'textlink_top' => self::HEADER_LINK,
                    'textlink_hide' => self::HIDDEN_LINK,
                ],
            ], 200),
        ]);

        $client = $this->app->make(TextlinkClient::class);

        self::assertSame(self::HEADER_LINK, $client->render('text_header', 'publisher.example.com'));
        self::assertSame(
            TextlinkClient::HIDDEN_WRAPPER_OPEN . self::HIDDEN_LINK . TextlinkClient::HIDDEN_WRAPPER_CLOSE,
            $client->render('hidden_footer', 'publisher.example.com')
        );
    }

    public function test_blade_directive_and_global_helper_render_raw_html(): void
    {
        Http::fake([
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::response($this->v2Payload(), 200),
        ]);

        $helperResult = seopul_textlink('footer');
        self::assertInstanceOf(HtmlString::class, $helperResult);
        self::assertSame(self::FOOTER_LINK . "\r\n", $helperResult->toHtml());

        $bladeOutput = Blade::render("<footer>@seopulTextlink('footer')@seopulTextlink('text_hidden')</footer>");
        self::assertStringContainsString(self::FOOTER_LINK, $bladeOutput);
        self::assertStringContainsString('class="seopul-textlink-hidden"', $bladeOutput);
        self::assertStringContainsString(self::HIDDEN_LINK, $bladeOutput);
    }

    public function test_fail_open_on_http_500_and_error_backoff(): void
    {
        Http::fake([
            'https://mock.seopul.test/test-secret-domain-key-123.json' => Http::response('Internal Server Error', 500),
        ]);

        $client = $this->app->make(TextlinkClient::class);

        self::assertSame('', $client->render('footer'));

        self::assertSame('', $client->render('text_header'));

        Http::assertSentCount(1);
    }

    public function test_fail_open_on_connection_timeout(): void
    {
        Http::fake(static function (): never {
            throw new ConnectionException('Connection timed out');
        });

        $client = $this->app->make(TextlinkClient::class);

        self::assertSame('', $client->render('footer'));
        self::assertSame('', seopul_textlink('footer')->toHtml());
    }

    public function test_caches_http_200_and_serves_stale_while_error(): void
    {
        $client = new TextlinkClient(
            domainKey: 'cache-test-key',
            baseUrl: 'https://cdn.seopul.test',
            cacheTtl: 900,
            connectTimeout: 1.5,
            timeout: 3.0,
            errorBackoffTtl: 60,
        );

        Http::fake([
            'https://cdn.seopul.test/cache-test-key.json' => Http::sequence()
                ->push($this->v2Payload(), 200)
                ->push('Service Unavailable', 503),
        ]);

        self::assertSame(self::FOOTER_LINK . "\r\n", $client->render('footer'));

        self::assertSame(self::HEADER_LINK . "\r\n", $client->render('header'));
        Http::assertSentCount(1);

        $hash = hash('sha256', 'https://cdn.seopul.test|cache-test-key');
        Cache::forget('seopul:tl:fresh:' . $hash);

        self::assertSame(self::FOOTER_LINK . "\r\n", $client->render('footer'));
        Http::assertSentCount(2);

        self::assertSame(self::HEADER_LINK . "\r\n", $client->render('header'));
        Http::assertSentCount(2);
    }

    public function test_zero_cache_ttl_disables_caching(): void
    {
        $client = new TextlinkClient(
            domainKey: 'nocache-key',
            baseUrl: 'https://cdn.seopul.test',
            cacheTtl: 0,
        );

        Http::fake([
            'https://cdn.seopul.test/nocache-key.json' => Http::response($this->v2Payload(), 200),
        ]);

        self::assertSame(self::FOOTER_LINK . "\r\n", $client->render('footer'));
        self::assertSame(self::FOOTER_LINK . "\r\n", $client->render('footer'));
        Http::assertSentCount(2);
    }

    public function test_custom_textlink_base_url_and_rawurlencode_domain_key(): void
    {
        $client = new TextlinkClient(
            domainKey: 'key with/special',
            baseUrl: 'https://dataseo-cdn.seopul.com/',
            cacheTtl: 0,
        );

        Http::fake([
            'https://dataseo-cdn.seopul.com/key%20with%2Fspecial.json' => Http::response($this->v2Payload(), 200),
        ]);

        self::assertSame(self::FOOTER_LINK . "\r\n", $client->render('footer'));
        Http::assertSent(static function (Request $request): bool {
            return $request->url() === 'https://dataseo-cdn.seopul.com/key%20with%2Fspecial.json';
        });
    }
}
