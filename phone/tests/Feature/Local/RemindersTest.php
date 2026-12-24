<?php

namespace Tests\Feature\Local;

use Blutrixx\Alarms\Alarms;
use Tests\TestCase;

/** B5: the reminders plan (the whole plan sent each time, stale ones canceled) and what Background health reads. */
class RemindersTest extends TestCase
{
    /** A phone: Android's alarm list in memory. */
    private function phone(array $status = ['notifications' => true, 'exactAlarms' => false, 'batteryUnrestricted' => false, 'sdk' => 34, 'manufacturer' => 'Infinix']): object
    {
        $fake = new class($status) extends Alarms
        {
            public array $scheduled = [];

            public array $canceled = [];

            public int $configured = 0;

            public array $fired = [];

            public function __construct(public array $state) {}

            public function configure(): array
            {
                $this->configured++;

                return [];
            }

            public function schedule(string $id, string $title, string $body, array $times, ?string $url = null, int $snoozeMinutes = 0, bool $screen = false, ?string $doneUrl = null): array
            {
                $this->scheduled[$id] = compact('title', 'body', 'times', 'url', 'snoozeMinutes', 'screen');

                return ['status' => 'success'];
            }

            public function cancel(string $id): array
            {
                unset($this->scheduled[$id]);
                $this->canceled[] = $id;

                return [];
            }

            public function pending(): array
            {
                return ['items' => array_map(fn ($id, $r) => ['id' => $id, 'title' => $r['title'], 'next' => $r['times'][0], 'remaining' => count($r['times'])], array_keys($this->scheduled), $this->scheduled)];
            }

            public function status(): array
            {
                return $this->state;
            }

            public function history(int $limit = 50): array
            {
                return ['items' => $this->fired];
            }
        };
        $this->app->instance(Alarms::class, $fake);

        return $fake;
    }

    public function test_outside_the_phone_app_nothing_is_scheduled_and_the_screen_knows(): void
    {
        $status = $this->getJson('/api/local/reminders/status')->assertOk()->json('data');
        $this->assertFalse($status['on_device']);
        $this->assertNull($status['notifications']);
        $this->assertSame([], $status['pending']);
    }

    public function test_status_reads_what_android_allows_what_waits_and_what_fired_last(): void
    {
        $phone = $this->phone();
        $phone->scheduled['tasks:POS-1'] = ['title' => 'Count the shelves', 'body' => '', 'times' => [time() + 3600], 'url' => null, 'snoozeMinutes' => 0, 'screen' => false];
        $phone->scheduled['bootbox:test'] = ['title' => 'Test reminder', 'body' => '', 'times' => [time() + 10], 'url' => null, 'snoozeMinutes' => 0, 'screen' => false];
        $phone->fired = [['id' => 'tasks:POS-0', 'title' => 'Earlier', 'due' => 100, 'firedAt' => 104, 'shown' => true, 'source' => 'alarm']];

        $s = $this->getJson('/api/local/reminders/status')->assertOk()->json('data');
        $this->assertSame([true, true, false, false, 34, 'Infinix'], [$s['on_device'], $s['notifications'], $s['exact_alarms'], $s['battery_unrestricted'], $s['sdk'], $s['manufacturer']]);
        $this->assertSame(['tasks:POS-1'], array_column($s['pending'], 'id'), 'the test reminder is not shown as work');
        $this->assertSame(['tasks:POS-0', 104, true], [$s['last_fired']['id'], $s['last_fired']['fired_at'], $s['last_fired']['shown']]);
        $this->assertSame(1, $phone->configured);
    }

    public function test_the_whole_plan_is_scheduled_and_what_is_no_longer_wanted_is_canceled(): void
    {
        $phone = $this->phone();
        $later = time() + 7200;
        $phone->scheduled['tasks:old'] = ['title' => 'Deleted task', 'body' => '', 'times' => [$later], 'url' => null, 'snoozeMinutes' => 0, 'screen' => false];
        $phone->scheduled['other:keep'] = ['title' => 'Another family', 'body' => '', 'times' => [$later], 'url' => null, 'snoozeMinutes' => 0, 'screen' => false];

        $plan = [
            ['id' => 'tasks:POS-1', 'title' => 'Count the shelves', 'body' => 'Due today', 'times' => [$later, $later + 86400], 'url' => 'bootbox://tasks/POS-1', 'snooze' => 10],
            ['id' => 'tasks:POS-2', 'title' => 'Past', 'times' => [time() - 60]],
        ];
        $r = $this->postJson('/api/local/reminders/plan', ['family' => 'tasks:', 'plan' => $plan])->assertOk()->json('data');

        $this->assertSame(['scheduled' => 1, 'canceled' => 1], $r, 'the one with only past times is skipped, the deleted one is canceled');
        $this->assertEqualsCanonicalizing(['tasks:POS-1', 'other:keep'], array_keys($phone->scheduled), 'another family is left alone');
        $this->assertSame(['Count the shelves', 'bootbox://tasks/POS-1', 10, [$later, $later + 86400]], [$phone->scheduled['tasks:POS-1']['title'], $phone->scheduled['tasks:POS-1']['url'], $phone->scheduled['tasks:POS-1']['snoozeMinutes'], $phone->scheduled['tasks:POS-1']['times']]);

        // sending the same plan again changes nothing; an empty plan clears the family
        $this->postJson('/api/local/reminders/plan', ['family' => 'tasks:', 'plan' => $plan])->assertOk()->assertJsonPath('data.canceled', 0);
        $this->postJson('/api/local/reminders/plan', ['family' => 'tasks:', 'plan' => []])->assertOk()->assertJsonPath('data.canceled', 1);
        $this->assertSame(['other:keep'], array_keys($phone->scheduled));
    }

    public function test_a_plan_stays_in_its_family_and_ids_are_plain(): void
    {
        $this->phone();
        $this->postJson('/api/local/reminders/plan', ['family' => 'tasks:', 'plan' => [['id' => 'other:x', 'title' => 'x', 'times' => [time() + 100]]]])->assertStatus(422)->assertJsonValidationErrors('plan');
        $this->postJson('/api/local/reminders/plan', ['family' => 'tasks:', 'plan' => [['id' => 'tasks:bad id!', 'title' => 'x', 'times' => [time() + 100]]]])->assertStatus(422);
        $this->postJson('/api/local/reminders/plan', ['family' => 'bootbox:', 'plan' => []])->assertStatus(422)->assertJsonValidationErrors('family');
        $this->postJson('/api/local/reminders/plan', ['family' => 'tasks', 'plan' => []])->assertStatus(422);
    }

    public function test_the_test_reminder_is_ten_seconds_away_and_the_test_alarm_rings_over_the_lock_screen(): void
    {
        $phone = $this->phone();
        $this->postJson('/api/local/reminders/test')->assertOk();
        $this->assertSame(['Test reminder', false], [$phone->scheduled['bootbox:test']['title'], $phone->scheduled['bootbox:test']['screen']]);
        $this->assertEqualsWithDelta(time() + 10, $phone->scheduled['bootbox:test']['times'][0], 2);
        $this->postJson('/api/local/reminders/test', ['alarm' => true])->assertOk();
        $this->assertSame(['Test alarm', true], [$phone->scheduled['bootbox:test']['title'], $phone->scheduled['bootbox:test']['screen']]);
    }

    public function test_settings_pages_are_a_short_list(): void
    {
        $this->phone();
        $this->postJson('/api/local/reminders/open-settings', ['page' => 'battery'])->assertOk();
        $this->postJson('/api/local/reminders/open-settings', ['page' => 'wifi'])->assertStatus(422)->assertJsonValidationErrors('page');
    }
}
