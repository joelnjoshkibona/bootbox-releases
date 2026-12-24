<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationDeliveriesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use Illuminate\Support\Carbon;
use Tests\Support\WorksWithApprovals;
use Tests\TestCase;

/**
 * Approval notifications: a notification_deliveries row per user, channel and event; opt-outs, missing
 * phone or app, quiet hours, required steps; the Notifications tab, remind now, the scheduled reminders and the
 * personal settings.
 */
class ApprovalNotificationsTest extends TestCase
{
    use WorksWithApprovals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-15 10:00:00')); // EAT, outside the default quiet hours
        $this->setUpApprovals();
    }

    protected function tearDown(): void
    {
        $this->tearDownApprovals();
        parent::tearDown();
    }

    private function deliveries(string $event, ?int $userId = null): array
    {
        return NotificationDeliveriesModel::query()->where('event', $event)->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->orderBy('id')->get()->mapWithKeys(fn ($d) => [$d->channel => [$d->status, $d->skip_reason]])->all();
    }

    public function test_a_waiting_step_tells_its_approvers_on_the_workflow_channels(): void
    {
        UserDeviceTokensModel::query()->create(['user_id' => $this->amina->id, 'token' => 'fcm-token', 'platform' => 'android', 'is_active' => true, 'created_by_id' => $this->amina->id]);

        $this->raised('Jobs.reopen');

        $this->assertSame(['in_app' => ['sent', null], 'sms' => ['sent', null], 'push' => ['sent', null]], $this->deliveries('waiting', $this->amina->id));
        $this->assertSame(1, NotificationsModel::query()->where('recipient_user_id', $this->amina->id)->where('channel', 'inapp')->where('source_type', 'request')->count());
    }

    public function test_skips_say_why_and_required_steps_ignore_opt_outs(): void
    {
        // Omari is the approver: no app, SMS turned off.
        $type = $this->type('Claims.create');
        $step = RequestTypeStepsModel::query()->where('request_type_id', $type->id)->first();
        $step->update(['approver_role_ids' => [], 'approver_user_ids' => [$this->omari->id]]);
        $this->putJson('/api/my-notification-settings', ['email' => true, 'sms' => false, 'push' => true], $this->as($this->omari))->assertOk()
            ->assertJsonPath('data', ['email' => true, 'sms' => false, 'push' => true, 'has_phone' => true, 'has_push' => false]);

        $first = $this->raised('Claims.create');
        $this->assertSame(['in_app' => ['sent', null], 'sms' => ['skipped', 'opted_out'], 'push' => ['skipped', 'no_app']], $this->deliveries('waiting', $this->omari->id));

        // A step whose channels are required reaches him by SMS anyway.
        $this->postJson("/api/requests/{$first->uuid}/cancel", [], $this->as($this->rehema))->assertOk();
        NotificationDeliveriesModel::query()->delete();
        $step->update(['notify_channels' => ['in_app', 'email', 'sms'], 'notify_required' => true]);
        $this->raised('Claims.create', 'Second one');
        $this->assertSame(['in_app' => ['sent', null], 'email' => ['sent', null], 'sms' => ['sent', null]], $this->deliveries('waiting', $this->omari->id));
    }

    public function test_quiet_hours_hold_sms_and_push_until_they_end(): void
    {
        $this->travelTo(Carbon::parse('2026-10-15 21:30:00'));
        UserDeviceTokensModel::query()->create(['user_id' => $this->amina->id, 'token' => 'fcm-token', 'platform' => 'android', 'is_active' => true, 'created_by_id' => $this->amina->id]);

        $request = $this->raised('Jobs.reopen');

        $held = NotificationDeliveriesModel::query()->where('user_id', $this->amina->id)->where('status', 'held')->get();
        $this->assertSame(['push', 'sms'], $held->pluck('channel')->sort()->values()->all());
        $this->assertSame('2026-10-16 07:00:00', $held->first()->release_at->format('Y-m-d H:i:s'));

        $tab = $this->getJson("/api/requests/{$request->uuid}/notifications", $this->as($this->rehema))->assertOk()->json('data.groups.0');
        $this->assertSame('waiting', $tab['event']);
        $this->assertSame('Amina Juma', $tab['to']['name']);
        $this->assertSame('The owner', $tab['step']);
        $this->assertSame([
            ['channel' => 'in_app', 'status' => 'sent', 'why' => ''],
            ['channel' => 'sms', 'status' => 'held', 'why' => 'quiet hours, sends at 07:00'],
            ['channel' => 'push', 'status' => 'held', 'why' => 'quiet hours, sends at 07:00'],
        ], $tab['items']);

        $this->travelTo(Carbon::parse('2026-10-16 07:05:00'));
        $this->artisan('approvals:notify')->assertExitCode(0);
        $this->assertSame(0, NotificationDeliveriesModel::query()->where('status', 'held')->count());
        $items = $this->getJson("/api/requests/{$request->uuid}/notifications", $this->as($this->rehema))->assertOk()->json('data.groups.0.items');
        $this->assertSame('held for quiet hours, sent at 07:00', $items[1]['why']);
    }

    public function test_quiet_hours_follow_the_organization_setting(): void
    {
        $this->travelTo(Carbon::parse('2026-10-15 21:30:00'));
        CurrentOrganization::instance()->run($this->org, fn () => OrganizationSettings::put('quiet_hours', json_encode(['on' => false, 'from' => '20:00', 'to' => '07:00'])));

        $this->raised('Jobs.reopen');

        $this->assertSame(0, NotificationDeliveriesModel::query()->where('status', 'held')->count());
    }

    public function test_an_escalation_tells_the_owner_and_a_decision_tells_the_requester(): void
    {
        // Nobody holds the Supervisor role: the step escalates to the owners and admins, and the Owner is told.
        $supervisor = $this->makeCustomRole($this->org, 'Supervisor', ['Requests.list']);
        RequestTypeStepsModel::query()->where('request_type_id', $this->type('Visits.confirm')->id)->update(['approver_role_ids' => json_encode([$supervisor->id])]);
        $request = $this->raised('Visits.confirm');

        $this->assertSame('sent', $this->deliveries('escalate', $this->amina->id)['in_app'][0]);
        $this->assertArrayHasKey('in_app', $this->deliveries('waiting', $this->omari->id));

        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve'], $this->as($this->omari))->assertOk()
            ->assertJsonPath('data.steps.0.escalated', true)
            ->assertJsonPath('data.steps.0.users.1.why', 'Escalated: Admin');
        $this->assertSame(['in_app' => ['sent', null], 'sms' => ['skipped', 'no_phone'], 'push' => ['skipped', 'no_app']], $this->deliveries('decision', $this->rehema->id), 'the workflow channels as they were when decided');
    }

    public function test_reminders_go_every_remind_hours_up_to_remind_max_and_remind_now_counts(): void
    {
        $request = $this->raised('Assets.count');
        $tab = fn () => $this->getJson("/api/requests/{$request->uuid}/notifications", $this->as($this->rehema))->assertOk()->json('data.next_reminder');

        $this->assertSame(['done' => false, 'in_hours' => 24, 'n' => 1, 'max' => 3], $tab());

        $this->travelTo(Carbon::parse('2026-10-16 10:01:00'));
        $this->artisan('approvals:notify');
        $this->assertSame(['done' => false, 'in_hours' => 24, 'n' => 2, 'max' => 3], $tab());

        $this->travelTo(Carbon::parse('2026-10-16 12:00:00'));
        $this->postJson("/api/requests/{$request->uuid}/remind", [], $this->as($this->rehema))->assertOk();
        $this->assertSame(['done' => false, 'in_hours' => 24, 'n' => 3, 'max' => 3], $tab());

        $this->travelTo(Carbon::parse('2026-10-17 12:30:00'));
        $this->artisan('approvals:notify');
        $this->assertSame(['done' => true, 'max' => 3], $tab());
        $this->travelTo(Carbon::parse('2026-10-19 12:30:00'));
        $this->artisan('approvals:notify');
        $this->assertSame(3, NotificationDeliveriesModel::query()->where('event', 'remind')->where('channel', 'in_app')->count());

        $groups = $this->getJson("/api/requests/{$request->uuid}/notifications", $this->as($this->rehema))->json('data.groups');
        $this->assertSame(['remind', 'remind', 'remind', 'waiting'], array_column($groups, 'event'));
    }

    public function test_closed_requests_get_no_more_reminders(): void
    {
        $request = $this->raised('Assets.count');
        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve'], $this->as($this->amina))->assertOk();

        $this->travelTo(Carbon::parse('2026-10-17 10:00:00'));
        $this->artisan('approvals:notify');

        $this->assertSame(0, NotificationDeliveriesModel::query()->where('event', 'remind')->count());
        $this->getJson("/api/requests/{$request->uuid}/notifications", $this->as($this->rehema))->assertOk()->assertJsonPath('data.next_reminder', null);
    }

    public function test_events_switched_off_on_the_workflow_send_nothing(): void
    {
        $type = $this->type('Assets.adjust');
        $settings = $type->notify_settings;
        $settings['events']['waiting'] = false;
        $type->update(['notify_settings' => $settings]);

        $this->raised('Assets.adjust');

        $this->assertSame(0, NotificationDeliveriesModel::query()->count());
    }

    public function test_personal_settings_keep_in_app_on_and_validate(): void
    {
        $this->getJson('/api/my-notification-settings', $this->as($this->rehema))->assertOk()
            ->assertJsonPath('data', ['email' => true, 'sms' => true, 'push' => true, 'has_phone' => false, 'has_push' => false]);
        $this->putJson('/api/my-notification-settings', ['email' => false], $this->as($this->rehema))->assertStatus(422);
        $this->putJson('/api/my-notification-settings', ['email' => false, 'sms' => true, 'push' => false], $this->as($this->rehema))->assertOk()
            ->assertJsonPath('data.email', false)->assertJsonPath('data.push', false);
    }
}
