<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Client;

final class SeopulResponse
{

    public function __construct(
        public readonly int $status,
        public readonly ?array $data = null,
        public readonly ?string $error = null,
    ) {
    }

    public function isOk(): bool
    {
        return $this->status === 200 && $this->data !== null;
    }

    public function isNotFound(): bool
    {
        return $this->status === 404;
    }
}
