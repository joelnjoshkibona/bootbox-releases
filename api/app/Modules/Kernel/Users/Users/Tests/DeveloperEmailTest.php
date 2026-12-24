<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Users\Users\Seeders\UsersSeeder;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\TestCase;

/** DEVELOPER_EMAIL gives the platform's developer account its real address on every seed (the seed data holds a placeholder). */
class DeveloperEmailTest extends TestCase
{
    private function developerEmail(): ?string
    {
        return UsersModel::query()->whereKey(UsersModel::DEVELOPER)->value('email');
    }

    public function test_without_the_setting_the_seeded_address_stays(): void
    {
        config(['app.developer_email' => null]);
        (new UsersSeeder)->run();

        $this->assertSame('developer@developer.com', $this->developerEmail());
    }

    public function test_with_the_setting_the_account_gets_that_address_and_keeps_it(): void
    {
        config(['app.developer_email' => 'real@example.test']);
        (new UsersSeeder)->run();
        $this->assertSame('real@example.test', $this->developerEmail());

        (new UsersSeeder)->run(); // a second deploy changes nothing
        $this->assertSame('real@example.test', $this->developerEmail());
        $this->assertSame(1, UsersModel::query()->where('email', 'real@example.test')->count());
    }

    public function test_an_address_someone_else_uses_is_not_taken_from_them(): void
    {
        UsersModel::factory()->create(['email' => 'taken@example.test']);
        config(['app.developer_email' => 'taken@example.test']);
        (new UsersSeeder)->run();

        $this->assertSame('developer@developer.com', $this->developerEmail());
    }
}
