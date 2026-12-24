<?php

namespace Tests\Conventions;

use Illuminate\Support\Facades\File;
use Tests\Support\BootboxFiles;
use Tests\TestCase;

/** The wording tests read Bootbox's files only: in a product, its own modules, docs, folders and nested products are its own. */
class BootboxFilesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/bootbox-files-'.uniqid();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** @param  array<string, string>  $files */
    private function make(array $files): array
    {
        foreach ($files as $path => $text) {
            File::ensureDirectoryExists(dirname($this->dir.'/'.$path));
            File::put($this->dir.'/'.$path, $text);
        }

        return array_keys($files);
    }

    private function layout(bool $product): array
    {
        return $this->make(array_filter([
            'product.json' => $product ? '{}' : null,
            'kit.json' => '{}',
            'README.md' => 'the product',
            'CLAUDE.md' => 'the product',
            'api/artisan' => '',
            'api/app/Modules/Kernel/Places/Locations/module.json' => '{"key": "Locations"}',
            'api/app/Modules/Custom/Work/Orders/module.json' => '{"key": "Orders"}',
            'api/app/Modules/Custom/Work/Orders/OrdersModel.php' => '<?php',
            'web/src/modules/locations/module.ts' => "const tabs = [{ key: 'overview' }]\nexport default defineModule({ key: 'Locations', tabs })",
            'web/src/modules/orders/module.ts' => "const tabs = [{ key: 'lines' }]\nexport default defineModule({ key: 'Orders', tabs })",
            'web/src/modules/orders/locales/en/orders.json' => '{}',
            'web/src/modules/notes/module.ts' => "defineModule({ key: 'Notes' })",
            'phone/ui/src/modules/orders/module.ts' => "defineModule({\n  key: 'Orders',\n})",
            'phone/ui/src/modules/orders/screens/OrdersPage.vue' => '<template />',
            'docs/help/locations.md' => '',
            'docs/bootbox/guide/1-layout.md' => '',
            'docs/decisions.md' => $product ? 'the product cites its decisions' : null,
            'tools/glossary/check.json' => '{}',
            'LEGACY/old.php' => $product ? '<?php' : null,
            'MOBILE_APP/product.json' => $product ? '{}' : null,
            'MOBILE_APP/ui/src/App.vue' => $product ? '<template />' : null,
        ], fn ($v) => $v !== null));
    }

    public function test_a_product_with_its_file_list_reads_only_the_listed_files(): void
    {
        $paths = $this->layout(product: true);
        $paths = [...$paths, ...$this->make([
            'web/tests/unit/orders.spec.ts' => '', // the product's own test, beside Bootbox's
            'docs/help/articles/en/orders.md' => '', // and its own help article
            'tools/help/build.js' => '', // a Bootbox file it changed: still read
            'MOBILE_APP/kit.json' => '{}',
        ])];
        File::put($this->dir.'/'.BootboxFiles::LIST, implode("\n", [
            'api/app/Modules/Kernel/Places/Locations/module.json', 'api/artisan', 'docs/help/locations.md', 'tools/help/build.js',
            'web/src/modules/locations/module.ts', 'MOBILE_APP/kit.json', // a nested product's file is never read
        ])."\n");

        $own = BootboxFiles::filter($this->dir, $paths);

        sort($own);
        $this->assertSame([
            'api/app/Modules/Kernel/Places/Locations/module.json',
            'api/artisan',
            'docs/help/locations.md',
            'tools/help/build.js',
            'web/src/modules/locations/module.ts',
        ], $own);
    }

    public function test_in_a_product_its_own_modules_docs_folders_and_nested_products_are_left_out(): void
    {
        $own = BootboxFiles::filter($this->dir, $this->layout(product: true));

        sort($own);
        $this->assertSame([
            'api/app/Modules/Kernel/Places/Locations/module.json',
            'api/artisan',
            'docs/bootbox/guide/1-layout.md',
            'docs/help/locations.md',
            'kit.json',
            'product.json',
            'tools/glossary/check.json',
            'web/src/modules/locations/module.ts',
            'web/src/modules/notes/module.ts', // a web module with no API module of its key is still read
        ], $own);
    }

    public function test_in_bootbox_every_file_is_read_but_a_custom_module_and_its_apps(): void
    {
        $paths = $this->layout(product: false);
        $own = BootboxFiles::filter($this->dir, $paths);

        $this->assertSame(array_values(array_filter($paths, fn ($p) => ! str_contains($p, 'Custom/') && ! str_contains($p, 'modules/orders/'))), $own);
        $this->assertContains('README.md', $own);
    }
}
