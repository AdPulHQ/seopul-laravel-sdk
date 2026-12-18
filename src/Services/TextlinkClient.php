<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use Seopul\LaravelSdk\SeopulGuestPost;
use Throwable;

class TextlinkClient
{
    public const HIDDEN_WRAPPER_OPEN = '<div class="seopul-textlink-hidden" style="position:absolute;left:-9999px;top:0;" aria-hidden="true">';
    public const HIDDEN_WRAPPER_CLOSE = '</div>';

    private const CANONICAL_ALIASES = [
        'top' => 'text_header',
        'header' => 'text_header',
        'textlink_top' => 'text_header',
        'text_header' => 'text_header',

        'footer' => 'text_footer',
        'text_footer' => 'text_footer',

        'hidden_footer' => 'text_hidden',
        'hidden' => 'text_hidden',
        'textlink_hide' => 'text_hidden',
        'text_hidden' => 'text_hidden',

        'home' => 'text_body',
        'body' => 'text_body',
        'textlink' => 'text_body',
        'textlink_home' => 'text_body',
        'text_body' => 'text_body',

        'breadcrumb' => 'text_breadcrumb',
        'text_breadcrumb' => 'text_breadcrumb',

        'sidebar' => 'text_sidebar',
        'text_sidebar' => 'text_sidebar',
    ];

    private const LEGACY_KEYS_BY_CANONICAL = [
        'text_header' => ['text_header', 'textlink_top', 'top', 'header'],
        'text_footer' => ['text_footer', 'footer'],
        'text_hidden' => ['text_hidden', 'textlink_hide', 'hidden_footer', 'hidden'],
        'text_body' => ['text_body', 'textlink', 'textlink_home', 'home', 'body'],
        'text_breadcrumb' => ['text_breadcrumb', 'breadcrumb'],
        'text_sidebar' => ['text_sidebar', 'sidebar'],
    ];

    public function __construct(
        private readonly string $domainKey,
        private readonly string $baseUrl = 'https://api.seopul.com',
        private readonly int $cacheTtl = 900,
        private readonly float $connectTimeout = 1.5,
        private readonly float $timeout = 3.0,
        private readonly int $errorBackoffTtl = 60,
    ) {
    }

    public function render(string $position, ?string $host = null): string
    {
        try {
            $trimmedPosition = trim($position);
            if ($trimmedPosition === '') {
                return '';
            }

            $payload = $this->fetchPayload();
            if ($payload === null || $payload === []) {
                return '';
            }

            [$html, $isHidden] = $this->resolvePosition($payload, $trimmedPosition, $host);
            if ($html === '') {
                return '';
            }

            if ($isHidden) {
                return self::HIDDEN_WRAPPER_OPEN . $html . self::HIDDEN_WRAPPER_CLOSE;
            }

            return $html;
        } catch (Throwable) {
            return '';
        }
    }

    public function renderHtml(string $position, ?string $host = null): HtmlString
    {
        return new HtmlString($this->render($position, $host));
    }

    public function invalidateCache(): void
    {
        $cacheHash = $this->cacheKeyHash();
        if ($cacheHash === null) {
            return;
        }

        $this->cacheForget('seopul:tl:fresh:' . $cacheHash);
        $this->cacheForget('seopul:tl:stale:' . $cacheHash);
        $this->cacheForget('seopul:tl:err:' . $cacheHash);
    }

    public function fetchPayload(): ?array
    {
        $domainKey = trim($this->domainKey);
        $cacheHash = $this->cacheKeyHash();
        if ($cacheHash === null) {
            return null;
        }

        $freshKey = 'seopul:tl:fresh:' . $cacheHash;
        $staleKey = 'seopul:tl:stale:' . $cacheHash;
        $backoffKey = 'seopul:tl:err:' . $cacheHash;

        if ($this->cacheTtl > 0) {
            $fresh = $this->cacheGetArray($freshKey);
            if ($fresh !== null) {
                return $fresh;
            }

            if ($this->cacheHas($backoffKey)) {
                return $this->cacheGetArray($staleKey);
            }
        }

        $url = $this->normalizedBaseUrl() . '/' . rawurlencode($domainKey) . '.json';

        try {
            $response = Http::acceptJson()
                ->withHeaders([
                    'User-Agent' => 'SeopulLaravelPlugin/' . SeopulGuestPost::VERSION,
                ])
                ->withOptions([
                    'connect_timeout' => max(0.1, $this->connectTimeout),
                    'timeout' => max(0.1, $this->timeout),
                ])
                ->get($url);

            if ($response->status() === 200) {
                $json = $response->json();
                if (is_array($json)) {
                    if ($this->cacheTtl > 0) {
                        $this->cachePut($freshKey, $json, $this->cacheTtl);
                        $this->cachePut($staleKey, $json, max($this->cacheTtl * 4, 86400));
                        $this->cacheForget($backoffKey);
                    }

                    return $json;
                }
            }
        } catch (Throwable) {

        }

        if ($this->cacheTtl > 0) {
            if ($this->errorBackoffTtl > 0) {
                $this->cachePut($backoffKey, 1, $this->errorBackoffTtl);
            }

            return $this->cacheGetArray($staleKey);
        }

        return null;
    }

    private function resolvePosition(array $payload, string $position, ?string $host): array
    {
        $lower = strtolower($position);
        $underscored = str_replace('-', '_', $lower);
        $canonical = self::CANONICAL_ALIASES[$underscored] ?? null;

        if (array_key_exists('data', $payload) && is_array($payload['data'])) {

            $data = $payload['data'];

            $aliases = is_array($payload['aliases'] ?? null) ? $payload['aliases'] : [];

            $resolvedKey = null;
            $html = null;

            foreach (array_unique([$position, $lower, $underscored]) as $candidate) {
                if (isset($data[$candidate]) && is_string($data[$candidate])) {
                    $resolvedKey = $candidate;
                    $html = $data[$candidate];
                    break;
                }
            }

            if ($html === null) {
                foreach (array_unique([$position, $lower, $underscored]) as $candidate) {
                    $aliasTarget = $aliases[$candidate] ?? null;
                    if (is_string($aliasTarget) && isset($data[$aliasTarget]) && is_string($data[$aliasTarget])) {
                        $resolvedKey = $aliasTarget;
                        $html = $data[$aliasTarget];
                        break;
                    }
                }
            }

            if ($html === null && $canonical !== null && isset($data[$canonical]) && is_string($data[$canonical])) {
                $resolvedKey = $canonical;
                $html = $data[$canonical];
            }

            if ($html === null || $html === '') {
                return ['', false];
            }

            $isHidden = ($resolvedKey === 'text_hidden') || ($canonical === 'text_hidden');

            return [$html, $isHidden];
        }

        $domainMap = $this->extractLegacyDomainMap($payload, $host);
        if ($domainMap === null) {
            return ['', false];
        }

        $candidates = [$position, $lower, $underscored];
        if ($canonical !== null) {
            $candidates[] = $canonical;
            foreach (self::LEGACY_KEYS_BY_CANONICAL[$canonical] ?? [] as $legacyKey) {
                $candidates[] = $legacyKey;
            }
        }

        foreach (array_unique($candidates) as $candidate) {
            if (isset($domainMap[$candidate]) && is_string($domainMap[$candidate]) && $domainMap[$candidate] !== '') {
                $resolvedLower = str_replace('-', '_', strtolower($candidate));
                $resolvedCanonical = self::CANONICAL_ALIASES[$resolvedLower] ?? $resolvedLower;
                $isHidden = ($resolvedCanonical === 'text_hidden') || ($canonical === 'text_hidden');

                return [$domainMap[$candidate], $isHidden];
            }
        }

        return ['', false];
    }

    private function extractLegacyDomainMap(array $payload, ?string $host): ?array
    {
        $candidateHosts = [];
        $effectiveHost = $host;
        if ($effectiveHost === null || trim($effectiveHost) === '') {
            try {
                if (function_exists('request') && request() !== null) {
                    $effectiveHost = request()->getHost();
                }
            } catch (Throwable) {
                $effectiveHost = null;
            }
        }

        if (is_string($effectiveHost) && trim($effectiveHost) !== '') {
            $normalizedHost = strtolower(trim($effectiveHost));
            $candidateHosts[] = $normalizedHost;
            if (str_starts_with($normalizedHost, 'www.')) {
                $candidateHosts[] = substr($normalizedHost, 4);
            } else {
                $candidateHosts[] = 'www.' . $normalizedHost;
            }
        }

        foreach ($payload as $key => $value) {
            if (!is_string($key) || !is_array($value)) {
                continue;
            }
            if (in_array(strtolower($key), $candidateHosts, true)) {
                return $value;
            }
        }

        foreach ($payload as $value) {
            if (is_array($value) && $value !== []) {
                return $value;
            }
        }

        return null;
    }

    private function cacheGetArray(string $key): ?array
    {
        try {
            $value = Cache::get($key);

            return is_array($value) ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function cacheHas(string $key): bool
    {
        try {
            return Cache::has($key);
        } catch (Throwable) {
            return false;
        }
    }

    private function cachePut(string $key, mixed $value, int $ttl): void
    {
        try {
            Cache::put($key, $value, $ttl);
        } catch (Throwable) {

        }
    }

    private function normalizedBaseUrl(): string
    {
        $trimmed = trim($this->baseUrl);

        return rtrim($trimmed !== '' ? $trimmed : 'https://api.seopul.com', '/');
    }

    private function cacheKeyHash(): ?string
    {
        $domainKey = trim($this->domainKey);
        if ($domainKey === '') {
            return null;
        }

        return hash('sha256', $this->normalizedBaseUrl() . '|' . $domainKey);
    }

    private function cacheForget(string $key): void
    {
        try {
            Cache::forget($key);
        } catch (Throwable) {

        }
    }
}
