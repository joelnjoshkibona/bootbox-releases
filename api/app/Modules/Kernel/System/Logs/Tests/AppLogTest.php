<?php

namespace App\Modules\Kernel\System\Logs\Tests;

use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Platform\Support\AppLog;
use App\Platform\Support\Sms\NjiwaSmsGateway;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * what the server builds writes to the Logs users can read, not only to Laravel's file: an APP_LOG line of
 * activity_logs with counts, ids and codes, never personal content, throttled when it repeats.
 */
class AppLogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        AppLog::reset();
    }

    /** @return Collection<int, ActivityLogsModel> */
    private function lines(string $module)
    {
        return ActivityLogsModel::query()->where('type', AppLog::TYPE)->where('module', $module)->orderBy('id')->get();
    }

    public function test_a_line_reaches_the_logs_with_its_counts_and_without_content(): void
    {
        AppLog::info('Probe', 'run.done', 'Run finished', ['sent' => 12, 'ok' => true, 'code' => 'UNREGISTERED', 'phone' => '+255 700 046 102', 'body' => 'Hello Amina, your order is ready']);

        $line = $this->lines('Probe')->sole();
        $this->assertSame(['run.done', 'Run finished'], [$line->action, $line->message]);
        $data = is_array($line->new_data) ? $line->new_data : json_decode((string) $line->new_data, true);
        // MySQL keeps a JSON object's keys in its own order: compare the keys sorted, the values exactly
        $expected = ['sent' => 12, 'ok' => true, 'code' => 'UNREGISTERED', 'level' => 'info'];
        ksort($expected);
        ksort($data);
        $this->assertSame($expected, $data, 'free text (a phone number, a message body) never reaches the log');
        $this->assertNull($line->organization_id, 'a platform line stays out of an organization\'s Recent activity');
    }

    public function test_a_repeated_line_is_throttled_to_the_first_five_then_every_tenth(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            AppLog::warning('Probe', 'loop', 'Again', ['n' => $i]);
        }

        $this->assertSame([1, 2, 3, 4, 5, 10, 20, 30], $this->lines('Probe')->map(fn ($l) => (is_array($l->new_data) ? $l->new_data : json_decode((string) $l->new_data, true))['n'])->all());
    }

    public function test_an_sms_call_logs_its_outcome_and_timing_but_not_the_number_or_the_text(): void
    {
        Http::fake(['sms.test/*' => Http::sequence()->push(['uuid' => 'abc'], 201)->push(['message' => 'Bad number'], 422)]);
        $sms = new NjiwaSmsGateway('https://sms.test/v1', 'key');
        $sms->send('+255700046102', 'Your code is 123456', 'ref-1');
        $sms->send('+255700000000', 'Your code is 654321', 'ref-2');

        $lines = $this->lines('Sms');
        $this->assertSame(['send.done', 'send.refused'], $lines->pluck('action')->all());
        $raw = $lines->map(fn ($l) => json_encode($l->toArray()))->implode(' ');
        $this->assertStringNotContainsString('255700046102', $raw);
        $this->assertStringNotContainsString('123456', $raw);
        $refused = json_decode((string) $lines->last()->new_data, true);
        $this->assertSame(422, $refused['status']);
        $this->assertIsInt($refused['ms']);
    }
}
