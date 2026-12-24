<?php

namespace App\Modules\Kernel\Users\Users\Seeders;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UsersSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/UsersSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    /**
     * The developer's password from the seed file is kept only in the tests and on a developer's own machine: local or
     * e2e, and served from this machine (a staging server left on APP_ENV=local still gets a random one).
     */
    public static function knownPasswordAllowed(): bool
    {
        if (app()->environment('testing')) {
            return true;
        }
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return app()->environment(['local', 'e2e'])
            && ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true) || preg_match('/\.(test|localhost|local)$/', $host) === 1);
    }

    private function warnDeveloper(): void
    {
        $this->command?->warn('The developer account has a random password: set yours with `php artisan bootbox:developer-password`.');
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('Users');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            UsersModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    // DEVELOPER_EMAIL (config app.developer_email) is the developer account's real address, kept on every seed
                    $developerEmail = $record['id'] == UsersModel::DEVELOPER ? config('app.developer_email') : null;
                    if ($developerEmail) {
                        $record['email'] = $developerEmail;
                    }

                    if ($existing = UsersModel::query()->where('id', $record['id'])->first()) {
                        if ($developerEmail && $existing->email !== $developerEmail && ! UsersModel::query()->where('email', $developerEmail)->where('id', '!=', $existing->id)->exists()) {
                            $existing->forceFill(['email' => $developerEmail])->save();
                        }
                        // a server seeded before the developer's password was random still accepts the published one
                        if ($record['id'] == UsersModel::DEVELOPER && ! self::knownPasswordAllowed() && Hash::check((string) $record['password'], (string) $existing->password)) {
                            $existing->forceFill(['password' => (string) Str::uuid(), 'password_set_at' => null])->save();
                            $existing->tokens()->delete();
                            $this->warnDeveloper();
                        }

                        continue;
                    }

                    // The developer account holds every permission: its password in this file is known to anyone who
                    // has Bootbox, so only a developer's own machine and the tests keep it. A server gets a random
                    // one, and the developer sets theirs with `php artisan bootbox:developer-password`.
                    if ($record['id'] == UsersModel::DEVELOPER && ! self::knownPasswordAllowed()) {
                        $record['password'] = (string) Str::uuid();
                        $record['password_set_at'] = null;
                        $this->warnDeveloper();
                    }

                    // The SYSTEM account (id 1) is never meant to be a real
                    // login -- give it a random, unrecoverable password
                    // instead of the JSON's literal "system" placeholder.
                    // UsersModel casts 'password' => 'hashed', so this plain
                    // UUID string is hashed once by Eloquent on create(); do
                    // NOT bcrypt() it here first (a prior version of this
                    // seeder did, which double-hashed against the cast and
                    // meant the DEVELOPER seed account's plaintext password
                    // never actually matched what got stored).
                    if ($record['id'] == 1) {
                        $record['password'] = (string) Str::uuid();
                    }

                    UsersModel::create($record);
                }
            });
        }
    }
}
