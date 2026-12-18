<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Seopul\LaravelSdk\Client\SeopulClient;
use Seopul\LaravelSdk\Http\Controllers\GuestPostController;
use Seopul\LaravelSdk\Http\Controllers\HealthController;
use Seopul\LaravelSdk\Http\Controllers\WebhookController;
use Seopul\LaravelSdk\Services\TextlinkClient;

class SeopulGuestPostServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/seopul.php', 'seopul');

        $this->app->singleton(SeopulClient::class, function ($app): SeopulClient {

            $config = (array) $app['config']->get('seopul', []);

            return new SeopulClient(
                domainKey: (string) ($config['domain_key'] ?? ''),
                apiBaseUrl: (string) ($config['api_base_url'] ?? 'https://api.seopul.com'),
                cacheTtl: (int) ($config['cache_ttl'] ?? 300),
                connectTimeout: (int) ($config['connect_timeout'] ?? 3),
                timeout: (int) ($config['timeout'] ?? 8),
            );
        });

        $this->app->singleton(TextlinkClient::class, function ($app): TextlinkClient {

            $config = (array) $app['config']->get('seopul', []);

            $textlinkBaseUrl = trim((string) ($config['textlink_base_url'] ?? ''));
            if ($textlinkBaseUrl === '') {
                $textlinkBaseUrl = (string) ($config['api_base_url'] ?? 'https://api.seopul.com');
            }

            return new TextlinkClient(
                domainKey: (string) ($config['domain_key'] ?? ''),
                baseUrl: $textlinkBaseUrl,
                cacheTtl: (int) ($config['textlink_cache_ttl'] ?? 900),
                connectTimeout: (float) ($config['textlink_connect_timeout'] ?? 1.5),
                timeout: (float) ($config['textlink_timeout'] ?? 3.0),
            );
        });
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'seopul');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/seopul.php' => $this->app->configPath('seopul.php'),
            ], 'seopul-config');

            $this->publishes([
                __DIR__ . '/../resources/views' => $this->app->resourcePath('views/vendor/seopul'),
            ], 'seopul-views');
        }

        $this->registerBladeDirectives();
        $this->registerRoutes();
    }

    protected function registerBladeDirectives(): void
    {
        Blade::directive('seopulTextlink', static function (string $expression): string {
            return '<?php echo app(\\' . TextlinkClient::class . '::class)->render(' . $expression . '); ?>';
        });
    }

    protected function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $rawPrefix = (string) config('seopul.prefix_path', '/gposts');
        $routePrefix = SeopulGuestPost::routePrefix($rawPrefix);

        $csrfMiddleware = array_values(array_filter([
            'Illuminate\\Foundation\\Http\\Middleware\\VerifyCsrfToken',
            'Illuminate\\Foundation\\Http\\Middleware\\ValidateCsrfToken',
            'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery',
            'App\\Http\\Middleware\\VerifyCsrfToken',
        ], static fn (string $class): bool => class_exists($class)));

        Route::prefix($routePrefix)
            ->group(static function () use ($csrfMiddleware): void {
                Route::get('/_seopul/health', HealthController::class)
                    ->name('seopul.health');

                Route::any('/_seopul/webhook', WebhookController::class)
                    ->name('seopul.webhook')
                    ->withoutMiddleware($csrfMiddleware);

                Route::get('/', [GuestPostController::class, 'index'])
                    ->name('seopul.index');

                Route::get('/{slug}', [GuestPostController::class, 'show'])
                    ->where('slug', '^(?!_seopul(?:/|$))[^/]+$')
                    ->name('seopul.show');
            });
    }
}
