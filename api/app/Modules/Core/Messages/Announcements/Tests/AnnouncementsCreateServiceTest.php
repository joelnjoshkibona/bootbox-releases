<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Http\UploadedFile;

class AnnouncementsCreateServiceTest extends AnnouncementsTestCase
{
    public function test_can_create_announcement_with_json_recipients(): void
    {
        $payload = [
            'title' => 'Test Announcement',
            'subject' => 'Hello there',
            'body_html' => '<p>Hello {{name}}</p>',
            'body_text' => 'Hello {{name}}',
            'recipients' => [
                ['type' => 'user', 'id' => UsersModel::DEVELOPER],
            ],
            'channels' => ['email'],
        ];

        $response = $this->postJson('/api/announcements/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.title', 'Test Announcement')
            ->assertJsonPath('data.status', 'draft');

        $this->assertDatabaseHas('announcements', [
            'title' => 'Test Announcement',
            'status' => 'draft',
        ]);
    }

    public function test_create_announcement_requires_recipients_or_csv_file(): void
    {
        $payload = [
            'title' => 'No Recipients Announcement',
            'subject' => 'Hello there',
            'body_html' => '<p>Hello</p>',
            'body_text' => 'Hello',
        ];

        $response = $this->postJson('/api/announcements/create', $payload);

        $response->assertStatus(422);

        $this->assertDatabaseMissing('announcements', ['title' => 'No Recipients Announcement']);
    }

    public function test_can_create_announcement_with_csv_file(): void
    {
        $csv = UploadedFile::fake()->createWithContent(
            'recipients.csv',
            "email,name\ntest@example.com,Test User\n"
        );

        $response = $this->post('/api/announcements/create', [
            'title' => 'CSV Announcement',
            'subject' => 'Hello there',
            'body_html' => '<p>Hello</p>',
            'body_text' => 'Hello',
            'csv_file' => $csv,
        ]);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.title', 'CSV Announcement');

        $this->assertNotNull($response->json('data.csv_media_id'));

        $this->assertDatabaseHas('announcements', [
            'title' => 'CSV Announcement',
        ]);
        $this->assertDatabaseHas('media', [
            'id' => $response->json('data.csv_media_id'),
            'extension' => 'csv',
        ]);
    }

    public function test_cannot_create_announcement_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/announcements/create', []);

        $response->assertStatus(403);
    }
}
