<?php

namespace Tests\Conventions;

use PHPUnit\Framework\TestCase;

/**
 * A product requires its own packages in composer.product.json, which composer install merges in, never in
 * composer.json: Bootbox's changes to composer.json then always apply to a product.
 */
class ProductPackagesTest extends TestCase
{
    private function json(string $file): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/'.$file), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_composer_merges_the_products_own_packages(): void
    {
        $composer = $this->json('composer.json');
        $this->assertArrayHasKey('wikimedia/composer-merge-plugin', $composer['require']);
        $this->assertTrue($composer['config']['allow-plugins']['wikimedia/composer-merge-plugin']);
        $this->assertSame(['composer.product.json'], $composer['extra']['merge-plugin']['include']);
    }

    public function test_bootbox_ships_the_products_file_empty(): void
    {
        // a product (its product.json at the repository's root) fills it with its own packages
        $api = dirname(__DIR__, 2); // the repository's root is the api's parent, or the api itself when it is the only part
        if (is_file($api.'/product.json') || is_file(dirname($api).'/product.json')) {
            $this->markTestSkipped("A product's own composer.product.json holds its packages.");
        }
        $product = $this->json('composer.product.json');
        $this->assertSame([], $product['require']);
        $this->assertSame([], $product['require-dev']);
    }
}
