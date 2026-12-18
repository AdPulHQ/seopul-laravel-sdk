<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Http\Controllers;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Seopul\LaravelSdk\Client\SeopulClient;
use Seopul\LaravelSdk\Events\SeopulWebhookReceived;
use Seopul\LaravelSdk\Services\TextlinkClient;
use stdClass;
use Throwable;

class WebhookController
{
    private const MAX_BODY_BYTES = 65536;

    private const CACHE_CLEAR_ACTIONS = [
        'create',
        'update',
        'delete',
        'renew',
        'expire',
        'schedule',
        'cancelled',
        'rejected',
        'end_time',
        'start_time',
        'rejected_gp_content',
    ];

    public function __construct(
        private readonly SeopulClient $seopulClient,
        private readonly TextlinkClient $textlinkClient,
        private readonly Dispatcher $events,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if (strtoupper($request->getRealMethod()) !== 'POST') {
            return $this->jsonResponse([
                'ok' => false,
                'success' => false,
                'error' => 'Method Not Allowed',
            ], 405, ['Allow' => 'POST']);
        }

        $expectedToken = trim((string) config('seopul.webhook_token', ''));
        if ($expectedToken === '') {
            return $this->jsonResponse([
                'ok' => false,
                'success' => false,
                'error' => 'Webhook not configured',
            ], 403);
        }

        $providedToken = $this->extractToken($request);
        if ($providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            return $this->jsonResponse([
                'ok' => false,
                'success' => false,
                'error' => 'Unauthorized',
            ], 401);
        }

        $rawBody = $request->getContent();
        if (strlen($rawBody) > self::MAX_BODY_BYTES) {
            return $this->jsonResponse([
                'ok' => false,
                'success' => false,
                'error' => 'Payload too large',
            ], 413);
        }

        $decodedObject = json_decode($rawBody, false);
        if (json_last_error() !== JSON_ERROR_NONE || !($decodedObject instanceof stdClass)) {
            return $this->jsonResponse([
                'ok' => false,
                'success' => false,
                'error' => 'Invalid JSON payload',
            ], 400);
        }

        $payload = json_decode($rawBody, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload)) {
            return $this->jsonResponse([
                'ok' => false,
                'success' => false,
                'error' => 'Invalid JSON payload',
            ], 400);
        }

        $rawType = $payload['type'] ?? '';
        $rawAction = $payload['action'] ?? '';
        $type = is_string($rawType) ? strtolower(trim($rawType)) : '';
        $action = is_string($rawAction) ? strtolower(trim($rawAction)) : '';

        $scope = 'none';
        $invalidated = false;

        if (in_array($action, self::CACHE_CLEAR_ACTIONS, true)) {
            if ($type === 'textlink') {
                $this->textlinkClient->invalidateCache();
                $scope = 'textlink';
                $invalidated = true;
            } elseif ($type === 'gp') {
                $this->seopulClient->invalidateCache();
                $scope = 'gp';
                $invalidated = true;
            }
        }

        try {
            $this->events->dispatch(new SeopulWebhookReceived(
                type: $type,
                action: $action,
                scope: $scope,
                invalidated: $invalidated,
                payload: $payload,
            ));
        } catch (Throwable) {

        }

        return $this->jsonResponse([
            'ok' => true,
            'success' => true,
            'type' => $type,
            'action' => $action,
            'scope' => $scope,
            'invalidated' => $invalidated,
            'message' => 'Webhook received.',
        ], 200);
    }

    private function extractToken(Request $request): string
    {
        $header = $request->header('X-Token', '');
        if (is_string($header) && $header !== '') {
            return trim($header);
        }

        $redirectHeader = $request->server('REDIRECT_HTTP_X_TOKEN');
        if (is_string($redirectHeader) && $redirectHeader !== '') {
            return trim($redirectHeader);
        }

        if (function_exists('getallheaders')) {
            $allHeaders = getallheaders();
            if (is_array($allHeaders)) {
                foreach ($allHeaders as $name => $value) {
                    if (is_string($name) && strcasecmp($name, 'X-Token') === 0 && is_string($value) && $value !== '') {
                        return trim($value);
                    }
                }
            }
        }

        return '';
    }

    private function jsonResponse(array $body, int $status, array $extraHeaders = []): JsonResponse
    {
        $response = response()
            ->json($body, $status)
            ->header('Content-Type', 'application/json; charset=utf-8')
            ->header('Cache-Control', 'no-store');

        foreach ($extraHeaders as $name => $value) {
            $response->header($name, $value);
        }

        return $response;
    }
}
