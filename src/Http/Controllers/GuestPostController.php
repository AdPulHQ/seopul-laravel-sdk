<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Seopul\LaravelSdk\Client\SeopulClient;
use Seopul\LaravelSdk\SeopulGuestPost;

class GuestPostController
{
    public function __construct(
        private readonly SeopulClient $client,
    ) {
    }

    public function index(Request $request): Response
    {
        $prefixPath = SeopulGuestPost::normalizePrefixPath((string) config('seopul.prefix_path', '/gposts'));

        $rawPage = $request->query('page', '1');
        $page = (is_scalar($rawPage) && preg_match('/^[1-9]\d*$/', (string) $rawPage) === 1)
            ? (int) $rawPage
            : 1;

        $rawOrder = $request->query('order_type');
        $orderType = null;
        if (is_scalar($rawOrder)) {
            $normalizedOrder = strtolower(trim((string) $rawOrder));
            if ($normalizedOrder === 'asc' || $normalizedOrder === 'desc') {
                $orderType = $normalizedOrder;
            }
        }

        $rawKeyword = $request->query('keyword');
        $keyword = null;
        if (is_scalar($rawKeyword)) {
            $cleaned = preg_replace('/[\x00-\x1F\x7F]/', '', (string) $rawKeyword);
            if (is_string($cleaned)) {
                $cleaned = trim($cleaned);
                if ($cleaned !== '') {
                    $keyword = mb_substr($cleaned, 0, 200);
                }
            }
        }

        $result = $this->client->fetchList($page, $orderType, $keyword);

        if ($result->isNotFound()) {
            return $this->renderNotFound($prefixPath);
        }

        if (!$result->isOk()) {
            return $this->renderUpstreamError($result->status, $result->error ?? 'Unable to load guest posts.');
        }

        $data = $result->data ?? [];
        $site = is_array($data['site'] ?? null) ? $data['site'] : [];
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        $pagination = is_array($data['pagination'] ?? null) ? $data['pagination'] : [];
        $filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];

        return response()
            ->view('seopul::list', [
                'site' => $site,
                'items' => $items,
                'pagination' => $pagination,
                'filters' => $filters,
                'prefixPath' => $prefixPath,
                'page' => $page,
                'orderType' => $orderType ?? 'desc',
                'keyword' => $keyword ?? '',
            ], 200)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    public function show(Request $request, string $slug): Response
    {
        $prefixPath = SeopulGuestPost::normalizePrefixPath((string) config('seopul.prefix_path', '/gposts'));

        $result = $this->client->fetchDetail($slug);

        if ($result->isNotFound()) {
            return $this->renderNotFound($prefixPath);
        }

        if (!$result->isOk()) {
            return $this->renderUpstreamError($result->status, $result->error ?? 'Unable to load guest post.');
        }

        $data = $result->data ?? [];
        $mode = (string) ($data['mode'] ?? 'detail');
        $site = is_array($data['site'] ?? null) ? $data['site'] : [];
        $content = is_array($data['content'] ?? null) ? $data['content'] : [];
        $related = is_array($data['related'] ?? null) ? $data['related'] : [];

        if ($mode === 'sample') {
            return response()
                ->view('seopul::sample', [
                    'site' => $site,
                    'content' => $content,
                    'prefixPath' => $prefixPath,
                ], 200)
                ->header('Content-Type', 'text/html; charset=utf-8');
        }

        return response()
            ->view('seopul::detail', [
                'site' => $site,
                'content' => $content,
                'related' => $related,
                'prefixPath' => $prefixPath,
            ], 200)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    private function renderNotFound(string $prefixPath): Response
    {
        return response()
            ->view('seopul::404', [
                'site' => [],
                'prefixPath' => $prefixPath,
            ], 404)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    private function renderUpstreamError(int $status, string $message): Response
    {
        $httpStatus = ($status === 503) ? 503 : 502;
        $safeMessage = e($message);

        $html = sprintf(
            '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Service Temporarily Unavailable</title></head><body><main><h1>Service Temporarily Unavailable</h1><p>%s</p></main></body></html>',
            $safeMessage
        );

        return response($html, $httpStatus)
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Cache-Control', 'no-store');
    }
}
