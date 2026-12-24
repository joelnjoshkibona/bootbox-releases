<?php

use App\Modules\Kernel\System\Logs\Middlewares\RequestLoggingMiddleware;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * error logs written before the redaction kept bearer tokens, cookies, passwords and codes; hide them the same way
 * (the URL loses its query string). Those rows also held their context JSON-encoded twice; they are stored once, as the
 * model's array cast reads them.
 */
return new class extends Migration
{
    public function up()
    {
        $logs = app(RequestLoggingMiddleware::class);
        $table = DB::connection('logs_'.env('DB_DRIVER', 'sqlite'))->table('error_logs');

        $table->clone()->whereNotNull('context')->orderBy('id')->select(['id', 'context'])->chunkById(500, function ($rows) use ($logs, $table) {
            foreach ($rows as $row) {
                $context = json_decode((string) $row->context, true);
                $context = is_string($context) ? json_decode($context, true) : $context;
                if (! is_array($context)) {
                    continue;
                }
                foreach (['headers', 'query', 'body'] as $key) {
                    if (is_array($context[$key] ?? null)) {
                        $context[$key] = $logs->redact($context[$key]);
                    }
                }
                if (is_string($context['url'] ?? null)) {
                    $context['url'] = strtok($context['url'], '?');
                }
                $table->clone()->where('id', $row->id)->update(['context' => json_encode($context)]);
            }
        });
    }

    public function down()
    {
        // Redacted values are gone for good.
    }
};
