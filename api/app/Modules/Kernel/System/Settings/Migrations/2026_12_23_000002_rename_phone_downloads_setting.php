<?php

use App\Modules\Kernel\System\Settings\SettingsModel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The setting that switches the phone app's public downloads off is now phone_downloads_enabled (the kit's word). A
 * database seeded before keeps its row and its value under the new key, so downloads an admin switched off stay off.
 */
return new class extends Migration
{
    private const WAS = 'mobile_downloads_enabled'; // glossary: allow (the old key, renamed here)

    private const NOW = 'phone_downloads_enabled';

    public function up(): void
    {
        $this->rename(self::WAS, self::NOW, 'Phone App Downloads Enabled');
    }

    public function down(): void
    {
        $this->rename(self::NOW, self::WAS, 'Mobile Downloads Enabled'); // glossary: allow (the old label)
    }

    private function rename(string $from, string $to, string $label): void
    {
        if (! Schema::hasTable('settings') || DB::table('settings')->where('key', $to)->exists()) {
            return;
        }
        if (DB::table('settings')->where('key', $from)->update(['key' => $to, 'label' => $label]) > 0) {
            try {
                SettingsModel::bustCache();
            } catch (Throwable) {
                // no cache store yet (a database made from nothing): nothing is cached either
            }
        }
    }
};
