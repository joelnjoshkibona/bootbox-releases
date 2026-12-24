<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;

class UsersEditServiceTest extends UsersTestCase
{
    public function test_can_edit_user(): void
    {
        $fixture = $this->createUserFixture();

        $payload = [
            'name' => 'Updated Name '.uniqid(),
            'username' => 'Updated Username '.uniqid(),
            'email' => 'test'.uniqid().'@example.com',
            'phone' => 'Updated Phone '.uniqid(),
            'password' => 'Updated Password '.uniqid(),
            'status_id' => StatusesModel::factory()->create()->id,
        ];

        $response = $this->putJson("/api/users/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.username', $payload['username'])
            ->assertJsonPath('data.email', $payload['email'])
            ->assertJsonPath('data.phone', $payload['phone'])
            ->assertJsonPath('data.status_id', $payload['status_id'])
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        // password is never returned (UsersModel::$hidden).
        $response->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('users', [
            'uuid' => $fixture->uuid,
            'name' => $payload['name'],
            'username' => $payload['username'],
            'email' => $payload['email'],
            'phone' => $payload['phone'],
            'status_id' => $payload['status_id'],
        ]);

        // UsersModel casts 'password' => 'hashed' -- the stored value is a
        // bcrypt hash of the plaintext, never the plaintext itself.
        $this->assertTrue(Hash::check(
            $payload['password'],
            UsersModel::where('uuid', $fixture->uuid)->value('password')
        ));
    }

    /**
     * Regression for a real live bug (found + fixed 2026-08-10):
     * password_set_at and last_logged_in_at used to be plain validated
     * fields on Edit, so a client-submitted value for either flowed straight
     * into $model->update($data) -- despite both being conceptually
     * system-only (written by the real password-set and login flows, not
     * the generic Edit form). Both are now absent from validateData()'s
     * rules entirely, so submitting them is silently ignored and the
     * existing stored values are left untouched.
     */
    public function test_password_set_at_and_last_logged_in_at_are_ignored_on_edit(): void
    {
        $fixture = $this->createUserFixture([
            'password_set_at' => '2020-01-01 00:00:00',
            'last_logged_in_at' => '2020-01-01 00:00:00',
        ]);

        $payload = [
            'name' => 'Updated Name '.uniqid(),
            'username' => 'Updated Username '.uniqid(),
            'email' => 'test'.uniqid().'@example.com',
            'phone' => 'Updated Phone '.uniqid(),
            'status_id' => StatusesModel::factory()->create()->id,
            'password_set_at' => now()->format('Y-m-d H:i:s'),
            'last_logged_in_at' => now()->format('Y-m-d H:i:s'),
        ];

        $response = $this->putJson("/api/users/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200);

        $this->assertTrue(Carbon::parse(UsersModel::where('uuid', $fixture->uuid)->value('password_set_at'))->equalTo(Carbon::parse('2020-01-01 00:00:00')));
        $this->assertTrue(Carbon::parse(UsersModel::where('uuid', $fixture->uuid)->value('last_logged_in_at'))->equalTo(Carbon::parse('2020-01-01 00:00:00')));
    }

    public function test_cannot_edit_user_without_permission(): void
    {
        $fixture = $this->createUserFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/users/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
