<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Seopul\LaravelSdk\SeopulGuestPost;

class HealthController
{
    public function __invoke(Request $request): JsonResponse
    {
        $expectedKey = (string) config('seopul.domain_key', '');
        $providedKey = (string) $request->header('X-Domain-Key', '');

        if ($expectedKey === '' || $providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
            return response()
                ->json(['error' => 'Unauthorized'], 401)
                ->header('Cache-Control', 'no-store');
        }

        $prefixPath = SeopulGuestPost::normalizePrefixPath((string) config('seopul.prefix_path', '/gposts'));

        return response()
            ->json([
                'status' => 'ok',
                'plugin' => SeopulGuestPost::PLATFORM,
                'version' => SeopulGuestPost::VERSION,
                'prefix_path' => $prefixPath,
                'capabilities' => ['guest_post', 'textlink', 'webhook'],
            ], 200)
            ->header('Cache-Control', 'no-store');
    }
}
