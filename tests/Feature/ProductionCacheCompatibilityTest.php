<?php

declare(strict_types=1);

namespace Seopul\LaravelSdk\Tests\Feature;

use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Seopul\LaravelSdk\Tests\TestCase;

class ProductionCacheCompatibilityTest extends TestCase
{
    public function test_no_env_calls_exist_inside_src_directory(): void
    {
        $srcDir = dirname(__DIR__, 2) . '/src';
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($srcDir));

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());
            self::assertDoesNotMatchRegularExpression(
                '/\benv\s*\(/i',
                $contents,
                sprintf('File %s must not call env() directly (S3 config:cache rule).', $file->getPathname())
            );
        }
    }

    public function test_all_seopul_routes_are_controller_routes_and_serializable_for_route_cache(): void
    {
        $seopulRoutes = [];

        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if (is_string($name) && str_starts_with($name, 'seopul.')) {
                $seopulRoutes[$name] = $route;
            }
        }

        self::assertArrayHasKey('seopul.health', $seopulRoutes);
        self::assertArrayHasKey('seopul.webhook', $seopulRoutes);
        self::assertArrayHasKey('seopul.index', $seopulRoutes);
        self::assertArrayHasKey('seopul.show', $seopulRoutes);

        foreach ($seopulRoutes as $name => $route) {
            $uses = $route->getAction('uses');
            self::assertIsString($uses, "Route {$name} must use a controller action string, not a closure.");

            $clone = clone $route;
            $clone->prepareForSerialization();
            $serialized = serialize($clone);
            self::assertNotEmpty($serialized);
        }
    }
}
