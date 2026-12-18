<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Events;

class SeopulWebhookReceived
{

    public function __construct(
        public readonly string $type,
        public readonly string $action,
        public readonly string $scope,
        public readonly bool $invalidated,
        public readonly array $payload,
    ) {
    }
}
