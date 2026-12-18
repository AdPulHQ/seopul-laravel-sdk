<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Seopul\LaravelSdk\Client\SeopulClient;
use Seopul\LaravelSdk\SeopulGuestPost;

class SeopulGuestPostTest extends TestCase
{
    public function test_version_constant_matches_version_file_and_composer_json(): void
    {
        $root = dirname(__DIR__, 2);
        $versionFile = trim((string) file_get_contents($root . '/VERSION'));
        $composer = json_decode((string) file_get_contents($root . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(SeopulGuestPost::VERSION, $versionFile);
        self::assertSame('seopul/laravel-sdk', $composer['name']);
        self::assertArrayNotHasKey('version', $composer);
        self::assertSame('laravel', SeopulGuestPost::PLATFORM);
    }

    public function test_normalize_prefix_path_valid_inputs(): void
    {
        self::assertSame('/gposts', SeopulGuestPost::normalizePrefixPath('/gposts'));
        self::assertSame('/gposts', SeopulGuestPost::normalizePrefixPath('gposts/'));
        self::assertSame('/gposts', SeopulGuestPost::normalizePrefixPath('///gposts///'));
        self::assertSame('/blog/guest-posts', SeopulGuestPost::normalizePrefixPath(' /blog//guest-posts/ '));
        self::assertSame('gposts', SeopulGuestPost::routePrefix('/gposts/'));
    }

    #[DataProvider('invalidPrefixProvider')]
    public function test_normalize_prefix_path_rejects_invalid_inputs(string $invalid): void
    {
        $this->expectException(InvalidArgumentException::class);
        SeopulGuestPost::normalizePrefixPath($invalid);
    }

    public static function invalidPrefixProvider(): array
    {
        return [
            'empty' => [''],
            'whitespace' => ['   '],
            'root slash' => ['/'],
            'multiple slashes' => ['///'],
            'dot dot traversal' => ['/gposts/../admin'],
            'single dot' => ['/gposts/.'],
            'internal space' => ['/guest posts'],
            'null byte' => ["/gposts\0"],
        ];
    }

    public function test_sanitize_slug(): void
    {
        self::assertSame('my-post-1', SeopulClient::sanitizeSlug('my-post-1'));
        self::assertSame('my-post-1', SeopulClient::sanitizeSlug('/my-post-1/'));
        self::assertNull(SeopulClient::sanitizeSlug(''));
        self::assertNull(SeopulClient::sanitizeSlug('../etc/passwd'));
        self::assertNull(SeopulClient::sanitizeSlug('nested/slug'));
        self::assertNull(SeopulClient::sanitizeSlug('bad\\slug'));
    }
}
