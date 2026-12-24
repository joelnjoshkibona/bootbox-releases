<?php

namespace App\Modules\Kernel\Users\Users\Commands;

use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use App\Modules\Kernel\Users\Users\Seeders\UsersSeeder;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Sets the developer account's password on a server, where the seed gives it a random one. It asks for the password
 * (never an argument, which a shell would keep in its history), checks it against the password rules, and signs the
 * account out everywhere.
 */
class DeveloperPasswordCommand extends Command
{
    protected $signature = 'bootbox:developer-password {--check : only say whether the developer account is set up (its address and its own password)}';

    protected $description = "Set the developer account's password (it asks for it)";

    public function handle(): int
    {
        $user = UsersModel::query()->find(UsersModel::DEVELOPER);
        if (! $user) {
            $this->error('There is no developer account yet: run `php artisan db:seed` first.');

            return self::FAILURE;
        }
        if ($this->option('check')) {
            return $this->check($user);
        }
        $password = (string) $this->secret('New password for '.$user->email);
        $again = (string) $this->secret('The new password again');
        $check = Validator::make(['password' => $password, 'password_confirmation' => $again], [
            'password' => ['required', 'confirmed', app(PasswordPolicy::class)->rule()],
        ]);
        if ($check->fails()) {
            foreach ($check->errors()->all() as $why) {
                $this->error($why);
            }

            return self::FAILURE;
        }
        $user->forceFill(['password' => $password, 'password_set_at' => now()])->save();
        $user->tokens()->delete();
        $this->info("The developer account's password is set; it is signed out everywhere.");

        return self::SUCCESS;
    }

    /**
     * A server is set up when the developer account has its real address (DEVELOPER_EMAIL: system alerts and its
     * emailed codes go there) and a password the developer set (never the seed's random one). A developer's own machine
     * and the tests keep the seeded account.
     */
    private function check(UsersModel $user): int
    {
        if (UsersSeeder::knownPasswordAllowed()) {
            return self::SUCCESS;
        }
        $missing = array_filter([
            config('app.developer_email') ? null : 'Set DEVELOPER_EMAIL in .env (the developer account\'s real address), then run `php artisan db:seed`.',
            $user->password_set_at ? null : 'Set the developer account\'s password: `php artisan bootbox:developer-password`.',
        ]);
        foreach ($missing as $what) {
            $this->error($what);
        }

        return $missing ? self::FAILURE : self::SUCCESS;
    }
}
