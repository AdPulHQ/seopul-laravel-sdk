<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Tests\Feature;

use Seopul\LaravelSdk\SeopulGuestPost;
use Seopul\LaravelSdk\Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_returns_200_with_valid_domain_key(): void
    {
        $response = $this->withHeaders([
            'X-Domain-Key' => 'test-secret-domain-key-123',
        ])->get('/gposts/_seopul/health');

        $response->assertStatus(200)
            ->assertExactJson([
                'status' => 'ok',
                'plugin' => 'laravel',
                'version' => SeopulGuestPost::VERSION,
                'prefix_path' => '/gposts',
                'capabilities' => ['guest_post', 'textlink', 'webhook'],
            ]);
        self::assertSame('0.3.0', SeopulGuestPost::VERSION);
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_health_with_trailing_slash_returns_200(): void
    {
        $response = $this->withHeaders([
            'X-Domain-Key' => 'test-secret-domain-key-123',
        ])->get('/gposts/_seopul/health/');

        $response->assertStatus(200)
            ->assertExactJson([
                'status' => 'ok',
                'plugin' => 'laravel',
                'version' => SeopulGuestPost::VERSION,
                'prefix_path' => '/gposts',
                'capabilities' => ['guest_post', 'textlink', 'webhook'],
            ]);
    }

    public function test_health_returns_401_when_header_missing(): void
    {
        $response = $this->get('/gposts/_seopul/health');

        $response->assertStatus(401)
            ->assertExactJson(['error' => 'Unauthorized']);
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_health_returns_401_when_key_invalid(): void
    {
        $response = $this->withHeaders([
            'X-Domain-Key' => 'wrong-key',
        ])->get('/gposts/_seopul/health');

        $response->assertStatus(401)
            ->assertExactJson(['error' => 'Unauthorized']);
        self::assertStringNotContainsString('test-secret-domain-key-123', (string) $response->getContent());
    }
}
