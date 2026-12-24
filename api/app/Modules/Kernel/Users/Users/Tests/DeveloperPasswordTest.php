<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Users\Users\Seeders\UsersSeeder;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The developer account holds every permission, and its password in the seed file is known to anyone who has Bootbox:
 * a server never keeps it. The developer sets theirs with `php artisan bootbox:developer-password`.
 */
class DeveloperPasswordTest extends TestCase
{
    private function published(): string
    {
        $data = json_decode(File::get(base_path('app/Modules/Kernel/Users/Users/Seeders/UsersSeederData.json')), true);

        return (string) collect($data['data'])->firstWhere('id', (int) UsersModel::DEVELOPER)['password'];
    }

    private function developer(): UsersModel
    {
        return UsersModel::query()->findOrFail(UsersModel::DEVELOPER);
    }

    private function onAServer(): void
    {
        $this->app['env'] = 'production';
    }

    public function test_a_server_seeds_the_developer_with_a_random_password(): void
    {
        $this->onAServer();
        (new UsersSeeder)->run();

        $this->assertFalse(Hash::check($this->published(), $this->developer()->password));
    }

    public function test_a_server_seeded_before_loses_the_published_password_on_its_next_seed(): void
    {
        (new UsersSeeder)->run(); // seeded the old way (as a local machine does)
        $this->developer()->createToken('an old session');
        $this->assertTrue(Hash::check($this->published(), $this->developer()->password));

        $this->onAServer();
        (new UsersSeeder)->run(); // the next deploy
        $this->assertFalse(Hash::check($this->published(), $this->developer()->password));
        $this->assertSame(0, $this->developer()->tokens()->count(), 'every session it opened ends');

        $mine = 'Dev3loper!Own';
        $this->developer()->forceFill(['password' => $mine])->save();
        (new UsersSeeder)->run(); // a password the developer set stays
        $this->assertTrue(Hash::check($mine, $this->developer()->password));
    }

    public function test_the_command_sets_the_developers_password_within_the_rules(): void
    {
        $this->onAServer();
        (new UsersSeeder)->run();

        $this->artisan('bootbox:developer-password')
            ->expectsQuestion('New password for developer@developer.com', 'short')
            ->expectsQuestion('The new password again', 'short')
            ->assertFailed();
        $this->artisan('bootbox:developer-password')
            ->expectsQuestion('New password for developer@developer.com', 'Dev3loper!Own')
            ->expectsQuestion('The new password again', 'Dev3loper!Own')
            ->assertSuccessful();
        $this->assertTrue(Hash::check('Dev3loper!Own', $this->developer()->password));
    }

    public function test_a_server_is_not_set_up_until_the_developer_has_an_address_and_their_own_password(): void
    {
        $this->onAServer();
        config(['app.developer_email' => null]);
        (new UsersSeeder)->run();
        $this->artisan('bootbox:developer-password --check')->assertFailed();

        config(['app.developer_email' => 'dev@example.test']);
        (new UsersSeeder)->run();
        $this->artisan('bootbox:developer-password --check')
            ->expectsOutputToContain('bootbox:developer-password')->assertFailed();

        $this->artisan('bootbox:developer-password')
            ->expectsQuestion('New password for dev@example.test', 'Dev3loper!Own')
            ->expectsQuestion('The new password again', 'Dev3loper!Own')
            ->assertSuccessful();
        $this->artisan('bootbox:developer-password --check')->assertSuccessful();
    }

    public function test_a_server_left_on_local_still_gets_a_random_password(): void
    {
        $this->app['env'] = 'local';
        config(['app.url' => 'https://staging.example.org']);
        (new UsersSeeder)->run();

        $this->assertFalse(Hash::check($this->published(), $this->developer()->password));
    }

    public function test_a_developers_own_machine_keeps_the_seeded_password(): void
    {
        $this->app['env'] = 'e2e';
        config(['app.url' => 'http://127.0.0.1:8121']);
        (new UsersSeeder)->run();

        $this->assertTrue(Hash::check($this->published(), $this->developer()->password));
    }
}
