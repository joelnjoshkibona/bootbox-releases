<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Tests\TestCase;

/** Found on a phone: a fresh install has no storage/framework/sessions (NativePHP leaves it out of the bundle). */
class StorageFoldersTest extends TestCase
{
    public function test_the_app_makes_its_own_storage_folders(): void
    {
        $sessions = storage_path('framework/sessions');
        $kept = glob($sessions.'/{,.}*', GLOB_BRACE) ?: [];
        $moved = $sessions.'.moved-by-test';
        rename($sessions, $moved);
        try {
            $this->assertDirectoryDoesNotExist($sessions);
            AppServiceProvider::ensureStorageFolders();
            $this->assertDirectoryExists($sessions);
        } finally {
            foreach (glob($moved.'/{,.}*', GLOB_BRACE) ?: [] as $f) {
                if (is_file($f)) {
                    rename($f, $sessions.'/'.basename($f));
                }
            }
            @rmdir($moved);
        }
        $this->assertCount(count($kept), glob($sessions.'/{,.}*', GLOB_BRACE) ?: []);
    }
}
