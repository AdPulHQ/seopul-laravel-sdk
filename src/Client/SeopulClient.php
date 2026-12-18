<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Client;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Seopul\LaravelSdk\SeopulGuestPost;
use Throwable;

class SeopulClient
{
    private const ENDPOINT_PATH = '/api/v1/public/guest-post/json';

    public function __construct(
        private readonly string $domainKey,
        private readonly string $apiBaseUrl = 'https://api.seopul.com',
        private readonly int $cacheTtl = 300,
        private readonly int $connectTimeout = 3,
        private readonly int $timeout = 8,
    ) {
    }

    public static function sanitizeSlug(string $slug): ?string
    {
        $cleaned = preg_replace('/[\x00-\x1F\x7F]/', '', $slug);
        if (!is_string($cleaned)) {
            return null;
        }

        $cleaned = trim($cleaned);
        $cleaned = trim($cleaned, '/');

        if (
            $cleaned === ''
            || str_contains($cleaned, '..')
            || str_contains($cleaned, '/')
            || str_contains($cleaned, '\\')
        ) {
            return null;
        }

        return $cleaned;
    }

    public function fetchList(int $page = 1, ?string $orderType = null, ?string $keyword = null): SeopulResponse
    {
        $safePage = max(1, $page);
        $safeOrder = null;
        if ($orderType !== null) {
            $lower = strtolower(trim($orderType));
            if ($lower === 'asc' || $lower === 'desc') {
                $safeOrder = $lower;
            }
        }

        $safeKeyword = null;
        if ($keyword !== null) {
            $cleanedKeyword = preg_replace('/[\x00-\x1F\x7F]/', '', $keyword);
            if (is_string($cleanedKeyword)) {
                $cleanedKeyword = trim($cleanedKeyword);
                if ($cleanedKeyword !== '') {
                    $safeKeyword = mb_substr($cleanedKeyword, 0, 200);
                }
            }
        }

        $params = [
            'domain_key' => $this->domainKey,
            'page' => $safePage,
        ];

        if ($safeOrder !== null) {
            $params['order_type'] = $safeOrder;
        }

        if ($safeKeyword !== null) {
            $params['keyword'] = $safeKeyword;
        }

        return $this->request($params);
    }

    public function fetchDetail(string $slug): SeopulResponse
    {
        $cleanSlug = self::sanitizeSlug($slug);
        if ($cleanSlug === null) {
            return new SeopulResponse(status: 404, error: 'Guest post not found.');
        }

        return $this->request([
            'domain_key' => $this->domainKey,
            'slug' => $cleanSlug,
        ]);
    }

    public function generationCacheKey(): string
    {
        return 'seopul:gp:gen:' . hash('sha256', rtrim($this->apiBaseUrl, '/') . '|' . $this->domainKey);
    }

    public function getCacheGeneration(): int
    {
        try {
            $value = Cache::get($this->generationCacheKey());
            if (is_int($value)) {
                return max(1, $value);
            }
            if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
                return max(1, (int) $value);
            }
        } catch (Throwable) {

        }

        return 1;
    }

    public function invalidateCache(): void
    {
        try {
            Cache::forever($this->generationCacheKey(), $this->getCacheGeneration() + 1);
        } catch (Throwable) {

        }
    }

    private function request(array $params): SeopulResponse
    {
        if (trim($this->domainKey) === '') {
            return new SeopulResponse(status: 503, error: 'Guest post service is not configured.');
        }

        $cacheKey = $this->cacheTtl > 0 ? $this->buildCacheKey($params) : null;

        if ($cacheKey !== null) {
            try {
                $cached = Cache::get($cacheKey);
                if (is_array($cached)) {
                    return new SeopulResponse(status: 200, data: $cached);
                }
            } catch (Throwable) {

            }
        }

        $endpoint = rtrim($this->apiBaseUrl, '/') . self::ENDPOINT_PATH;

        try {
            $response = Http::connectTimeout(max(1, $this->connectTimeout))
                ->timeout(max(1, $this->timeout))
                ->acceptJson()
                ->withHeaders([
                    'User-Agent' => 'SeopulLaravelPlugin/' . SeopulGuestPost::VERSION,
                ])
                ->get($endpoint, $params);
        } catch (ConnectionException) {
            return new SeopulResponse(status: 503, error: 'Content service is temporarily unavailable.');
        } catch (Throwable) {
            return new SeopulResponse(status: 502, error: 'Unable to load guest post content.');
        }

        $status = $response->status();

        if ($status === 200) {
            $json = $response->json();
            if (!is_array($json)) {
                return new SeopulResponse(status: 502, error: 'Unable to load guest post content.');
            }

            if ($cacheKey !== null) {
                try {
                    Cache::put($cacheKey, $json, $this->cacheTtl);
                } catch (Throwable) {

                }
            }

            return new SeopulResponse(status: 200, data: $json);
        }

        if ($status === 404) {
            return new SeopulResponse(status: 404, error: 'Guest post not found.');
        }

        if ($status === 503 || $status === 504) {
            return new SeopulResponse(status: 503, error: 'Content service is temporarily unavailable.');
        }

        return new SeopulResponse(status: 502, error: 'Unable to load guest post content.');
    }

    private function buildCacheKey(array $params): string
    {
        ksort($params);
        $encoded = json_encode($params);

        return 'seopul:gp:v' . $this->getCacheGeneration() . ':' . hash('sha256', rtrim($this->apiBaseUrl, '/') . '|' . ($encoded !== false ? $encoded : ''));
    }
}
