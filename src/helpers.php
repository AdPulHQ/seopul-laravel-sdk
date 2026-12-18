<?php

declare(strict_types=1);

use Illuminate\Support\HtmlString;
use Seopul\LaravelSdk\Services\TextlinkClient;

if (!function_exists('seopul_textlink')) {

    function seopul_textlink(string $position): HtmlString
    {
        try {
            return app(TextlinkClient::class)->renderHtml($position);
        } catch (Throwable) {
            return new HtmlString('');
        }
    }
}
