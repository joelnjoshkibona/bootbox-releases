<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Illuminate\Support\Facades\Queue;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * An organization's Owner switches which notifications it sends, for that organization only: the other organizations
 * keep theirs. Sign-in and account messages are always on, and a user without the permission cannot switch.
 */
class NotificationRulesTest extends TestCase
{
    use WorksInOrganizations;

    private function rules(array $headers): array
    {
        $this->app['auth']->forgetGuards();

        return collect($this->withHeaders($headers)->getJson('/api/notifications/rules')->assertOk()->json('data'))->keyBy('key')->all();
    }

    public function test_a_rule_switched_off_in_one_organization_still_sends_in_another(): void
    {
        Queue::fake();
        $kilima = $this->makeOrganization('Kilima Retail');
        $other = $this->makeOrganization('Another Shop');
        $amina = $this->makeMember($kilima, 'owner');
        $omari = $this->makeMember($other, 'owner');
        $kilimaOwner = $this->asMember($amina, $kilima);
        $otherOwner = $this->asMember($omari, $other);

        $this->withHeaders($kilimaOwner)->putJson('/api/notifications/rules/report.completed', ['on' => false])->assertOk();

        $this->assertFalse($this->rules($kilimaOwner)['report.completed']['on']);
        $this->assertTrue($this->rules($otherOwner)['report.completed']['on']);

        $sent = fn ($org, $user) => CurrentOrganization::instance()->run($org, fn () => app(NotificationDispatchService::class)->dispatch($user->id, 'report.completed', ['name' => 'Sales']));
        $this->assertSame([], $sent($kilima, $amina));
        $this->assertNotEmpty($sent($other, $omari));

        $this->app['auth']->forgetGuards();
        $this->withHeaders($kilimaOwner)->putJson('/api/notifications/rules/report.completed', ['on' => true])->assertOk();
        $this->assertNotEmpty($sent($kilima, $amina));
    }

    public function test_sign_in_messages_are_always_on_and_a_viewer_cannot_switch(): void
    {
        $kilima = $this->makeOrganization('Kilima Retail');
        $owner = $this->asMember($this->makeMember($kilima, 'owner'), $kilima);

        $this->withHeaders($owner)->putJson('/api/notifications/rules/auth.otp_sent', ['on' => false])->assertStatus(422);
        $this->assertTrue($this->rules($owner)['auth.otp_sent']['always_on']);
        $this->assertTrue($this->rules($owner)['auth.otp_sent']['on']);

        $this->app['auth']->forgetGuards();
        $viewer = $this->asMember($this->makeMember($kilima, 'viewer'), $kilima);
        $this->withHeaders($viewer)->putJson('/api/notifications/rules/report.completed', ['on' => false])->assertForbidden();
        $this->withHeaders($viewer)->getJson('/api/notifications/rules')->assertForbidden();
    }
}
