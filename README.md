# SEOPul Laravel SDK (`seopul/laravel-sdk`)

Official Laravel SDK for integrating **SEOPul Auto Guest Post**, **Textlinks**, and **Webhooks** into Laravel 10, 11, and 12 applications with zero database tables and full production cache compatibility.

## Requirements

- PHP `>= 8.1`
- Laravel `10.x`, `11.x`, or `12.x`

## Installation

### Composer (Recommended)

```bash
composer require seopul/laravel-sdk
```

The service provider (`Seopul\LaravelSdk\SeopulGuestPostServiceProvider`) is auto-discovered by Laravel.

### GitHub Release Archive

Download the latest archive from [GitHub Releases](https://github.com/AdPulHQ/seopul-laravel-sdk/releases/latest):

```bash
curl -fL -o seopul-laravel-sdk-latest.zip \
  https://github.com/AdPulHQ/seopul-laravel-sdk/releases/latest/download/seopul-laravel-sdk-latest.zip
unzip seopul-laravel-sdk-latest.zip -d packages/
```

Add the local path repository in `composer.json` and run `composer require seopul/laravel-sdk`.

## Configuration

Add the following variables to your `.env` file:

```dotenv
SEOPUL_DOMAIN_KEY=your-domain-key
SEOPUL_PREFIX_PATH=/gposts
SEOPUL_WEBHOOK_TOKEN=your-webhook-token
```

Optional overrides:

```dotenv
SEOPUL_API_BASE_URL=https://api.seopul.com
SEOPUL_CACHE_TTL=300
SEOPUL_TEXTLINK_BASE_URL=https://api.seopul.com
SEOPUL_TEXTLINK_CACHE_TTL=900
```

Optionally publish the config file and Blade views:

```bash
php artisan vendor:publish --tag=seopul-config
php artisan vendor:publish --tag=seopul-views
```

Refresh production caches after updating `.env`:

```bash
php artisan config:clear && php artisan config:cache
php artisan route:clear && php artisan route:cache
```

## Textlinks

Render approved textlinks in Blade templates or PHP:

```blade
@seopulTextlink('footer')
{!! seopul_textlink('header') !!}
```

Supported positions: `header`, `footer`, `body`, `breadcrumb`, `sidebar`.

## Webhooks

Configure `SEOPUL_WEBHOOK_TOKEN` in `.env` and point your SEOPul domain webhook to:

```text
POST https://yourdomain.com/gposts/_seopul/webhook
```

Optionally listen to `Seopul\LaravelSdk\Events\SeopulWebhookReceived` in your application event listeners.

## Verification

```bash
curl -i -H "X-Domain-Key: YOUR_DOMAIN_KEY" "https://yourdomain.com/gposts/_seopul/health"
```

## Documentation

Full integration documentation is available at [docs.seopul.com/publisher/domain-integration](https://docs.seopul.com/publisher/domain-integration).

## License

MIT
