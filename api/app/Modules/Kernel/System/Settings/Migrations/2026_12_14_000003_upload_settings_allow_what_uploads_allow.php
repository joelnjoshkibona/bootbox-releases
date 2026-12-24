<?php

use App\Modules\Kernel\System\Settings\SettingsModel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Max upload size and Allowed file types settings were shown but never read; uploads followed the code (500 MB and
 * its list). Now the settings narrow the code's limits, so their stored values become what uploads allowed until now:
 * nothing changes until an admin narrows them. A value an admin already changed is kept.
 */
return new class extends Migration
{
    private const SIZE_WAS = '10';

    private const SIZE_NOW = '500';

    private const TYPES_WAS = 'jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx,csv,zip';

    private const TYPES_NOW = 'jpg,jpeg,png,gif,svg,webp,bmp,ico,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,rtf,csv,zip,rar,7z,tar,gz,apk,mp3,wav,ogg,mp4,webm,mov,avi';

    public function up(): void
    {
        $this->change('max_upload_size_mb', self::SIZE_WAS, self::SIZE_NOW);
        $this->change('allowed_file_types', self::TYPES_WAS, self::TYPES_NOW);
    }

    public function down(): void
    {
        $this->change('max_upload_size_mb', self::SIZE_NOW, self::SIZE_WAS);
        $this->change('allowed_file_types', self::TYPES_NOW, self::TYPES_WAS);
    }

    private function change(string $key, string $from, string $to): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        $changed = DB::table('settings')->where('key', $key)->where(fn ($q) => $q->where('value', $from)->orWhereNull('value'))->update(['value' => $to])
            + DB::table('settings')->where('key', $key)->where('default_value', $from)->update(['default_value' => $to]);
        if ($changed > 0) {
            try {
                SettingsModel::bustCache();
            } catch (Throwable) {
                // no cache store yet (a database made from nothing): nothing is cached either
            }
        }
    }
};
