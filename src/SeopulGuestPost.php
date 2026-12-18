<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk;

use InvalidArgumentException;

final class SeopulGuestPost
{
    public const VERSION = '0.3.0';
    public const PLATFORM = 'laravel';

    public static function normalizePrefixPath(string $prefix): string
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $prefix) === 1) {
            throw new InvalidArgumentException('SEOPUL_PREFIX_PATH must not contain control characters.');
        }

        $trimmed = trim($prefix, " \t");

        if ($trimmed === '') {
            throw new InvalidArgumentException('SEOPUL_PREFIX_PATH must not be empty.');
        }

        if (preg_match('/\s/', $trimmed) === 1) {
            throw new InvalidArgumentException('SEOPUL_PREFIX_PATH must not contain whitespace.');
        }

        $collapsed = preg_replace('#/+#', '/', $trimmed) ?? $trimmed;
        $stripped = trim($collapsed, '/');

        if ($stripped === '') {
            throw new InvalidArgumentException('SEOPUL_PREFIX_PATH must not be "/".');
        }

        $segments = explode('/', $stripped);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidArgumentException('SEOPUL_PREFIX_PATH contains invalid path segments.');
            }
        }

        return '/' . $stripped;
    }

    public static function routePrefix(string $prefix): string
    {
        return ltrim(self::normalizePrefixPath($prefix), '/');
    }
}
