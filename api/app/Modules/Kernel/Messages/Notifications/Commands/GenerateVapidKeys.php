<?php

namespace App\Modules\Kernel\Messages\Notifications\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GenerateVapidKeys extends Command
{
    protected $signature = 'webpush:generate-keys';

    protected $description = 'Generate a VAPID key pair for Web Push notifications';

    public function handle(): void
    {
        $keys = VAPID::createVapidKeys();

        $this->newLine();
        $this->info('VAPID key pair generated. Add these to your .env files:');
        $this->newLine();
        $this->line('<fg=yellow>BACKEND/.env</>');
        $this->line("VAPID_PUBLIC_KEY={$keys['publicKey']}");
        $this->line("VAPID_PRIVATE_KEY={$keys['privateKey']}");
        $this->newLine();
        $this->line('<fg=yellow>FRONTEND/.env.local</>');
        $this->line("VITE_VAPID_PUBLIC_KEY={$keys['publicKey']}");
        $this->newLine();
    }
}
