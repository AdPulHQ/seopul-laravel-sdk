# Changelog

All notable changes to `seopul/laravel-sdk` are documented in this file.

## [0.3.0]

### Added
- Auto-discovered Laravel 10/11/12 service provider for Auto Guest Post routes, Blade views, and Textlink directives (`@seopulTextlink` / `seopul_textlink()`).
- Production cache compatibility (`php artisan config:cache` and `php artisan route:cache`).
- Authenticated health check (`GET {prefix}/_seopul/health`) and webhook receiver (`POST {prefix}/_seopul/webhook`) with `SeopulWebhookReceived` event dispatching.
