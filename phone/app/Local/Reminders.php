<?php

namespace App\Local;

use Blutrixx\Alarms\Alarms;
use Illuminate\Validation\ValidationException;

/**
 * B5: the phone's reminders, over the shared alarms plugin (Android's AlarmManager: they fire with the app closed).
 * A reminder is a list of times; Android is given the first and arms the next itself. The interface sends the WHOLE plan
 * (every reminder it wants, by id) each time its data changes or the app opens, and this schedules those and cancels the ones
 * of the same family that are no longer wanted: so the phone never keeps a reminder for something that was deleted.
 * Outside the phone app (a browser, tests) the plugin answers with an error and nothing is scheduled.
 */
class Reminders
{
    public const TEST_ID = 'bootbox:test';

    private bool $configured = false;

    public function __construct(private Alarms $alarms) {}

    /** What Android allows now, what is waiting and what fired last, for the Background health screen. */
    public function status(): array
    {
        $this->configure();
        $state = $this->alarms->status();
        $on = $this->onDevice($state);
        $pending = $on ? ($this->alarms->pending()['items'] ?? []) : [];
        $fired = $on ? ($this->alarms->history(1)['items'][0] ?? null) : null;

        return [
            'on_device' => $on,
            'notifications' => $on ? (bool) ($state['notifications'] ?? false) : null,
            'exact_alarms' => $on ? (bool) ($state['exactAlarms'] ?? false) : null,
            'battery_unrestricted' => $on ? (bool) ($state['batteryUnrestricted'] ?? false) : null,
            'sdk' => $state['sdk'] ?? null,
            'manufacturer' => $state['manufacturer'] ?? null,
            'pending' => array_values(array_filter($pending, fn ($p) => ($p['id'] ?? '') !== self::TEST_ID)),
            'last_fired' => $fired ? ['id' => $fired['id'], 'title' => $fired['title'], 'fired_at' => $fired['firedAt'], 'shown' => (bool) ($fired['shown'] ?? false)] : null,
        ];
    }

    /**
     * Schedules every reminder of the plan and cancels the pending ones of `$family` (an id prefix such as `tasks:`) that are not in it.
     *
     * @param  array<int, array{id: string, title: string, body?: string, times: int[], url?: ?string, snooze?: int, screen?: bool}>  $plan
     * @return array{scheduled: int, canceled: int}
     */
    public function plan(string $family, array $plan): array
    {
        $this->configure();
        $family = $this->family($family);
        $wanted = [];
        foreach ($plan as $r) {
            $id = $this->id((string) ($r['id'] ?? ''));
            if (! str_starts_with($id, $family)) {
                throw ValidationException::withMessages(['plan' => ["A reminder of this plan starts with {$family}."]]);
            }
            $times = array_values(array_filter(array_map('intval', (array) ($r['times'] ?? [])), fn ($t) => $t > time()));
            if ($times === []) {
                continue; // nothing left to remind about
            }
            $wanted[$id] = true;
            $this->alarms->schedule($id, mb_substr((string) $r['title'], 0, 120), mb_substr((string) ($r['body'] ?? ''), 0, 240), $times, $r['url'] ?? null, max(0, (int) ($r['snooze'] ?? 0)), (bool) ($r['screen'] ?? false));
        }
        $canceled = 0;
        foreach ($this->alarms->pending()['items'] ?? [] as $p) {
            if (str_starts_with((string) ($p['id'] ?? ''), $family) && ! isset($wanted[$p['id']])) {
                $this->alarms->cancel((string) $p['id']);
                $canceled++;
            }
        }

        return ['scheduled' => count($wanted), 'canceled' => $canceled];
    }

    /** One reminder in ten seconds (`alarm`: rings over the lock screen), to see that the phone lets reminders through. */
    public function test(bool $alarm): array
    {
        $this->configure();

        return $this->alarms->schedule(self::TEST_ID, $alarm ? 'Test alarm' : 'Test reminder', 'If you can read this, reminders reach you.', [time() + 10], null, 0, $alarm);
    }

    public function cancelAll(): array
    {
        return $this->alarms->cancelAll();
    }

    public function requestNotifications(): array
    {
        return $this->alarms->requestNotificationPermission();
    }

    public function openSettings(string $page): array
    {
        if (! in_array($page, ['notifications', 'exact', 'battery', 'autostart', 'app'], true)) {
            throw ValidationException::withMessages(['page' => ['Unknown settings page.']]);
        }

        return $this->alarms->openSettings($page);
    }

    /** On the phone: the plugin answered. Outside it says `status: error` (NOT_ON_DEVICE with no bridge, NO_DEVICE with no phone connected). */
    private function onDevice(array $state): bool
    {
        return ($state['status'] ?? null) !== 'error';
    }

    private function configure(): void
    {
        if (! $this->configured) {
            $this->alarms->configure();
            $this->configured = true;
        }
    }

    private function id(string $id): string
    {
        if (! preg_match('/^[A-Za-z0-9._:-]{1,80}$/', $id)) {
            throw ValidationException::withMessages(['plan' => ['A reminder id is letters, digits, dots, colons and dashes.']]);
        }

        return $id;
    }

    private function family(string $family): string
    {
        if (! preg_match('/^[A-Za-z0-9._-]{1,40}:$/', $family) || $family === 'bootbox:') {
            throw ValidationException::withMessages(['family' => ['A family is a short word and a colon (tasks:).']]);
        }

        return $family;
    }
}
