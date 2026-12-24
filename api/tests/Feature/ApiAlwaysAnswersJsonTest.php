<?php

namespace Tests\Feature;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Every /api route answers in JSON: a browser without a sign-in (a download link followed directly) gets 401, never a 500. */
class ApiAlwaysAnswersJsonTest extends TestCase
{
    public function test_a_protected_route_without_a_sign_in_or_a_json_accept_header_is_a_json_401(): void
    {
        $this->get('/api/locations/list', ['Accept' => '*/*'])
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_no_api_answer_is_kept_by_a_clients_cache_the_503_of_an_update_included(): void
    {
        $this->needsModule('PhoneReleases'); // its update answer is one of them
        $kept = fn ($response) => str_contains((string) $response->headers->get('Cache-Control'), 'no-store');

        $this->assertTrue($kept($this->getJson('/api/app/version')->assertOk()));
        $this->assertTrue($kept($this->getJson('/api/locations/list')->assertStatus(401)));
        $this->assertTrue($kept($this->getJson('/api/no-such-route')->assertStatus(404)));

        $this->artisan('down')->assertSuccessful();
        try {
            $this->assertTrue($kept($this->getJson('/api/app/version')->assertStatus(503)));
        } finally {
            $this->artisan('up');
        }
    }

    public function test_a_record_not_found_or_out_of_view_says_so_in_words_without_naming_a_class(): void
    {
        Route::post('/api/_test/missing-record', fn () => throw (new ModelNotFoundException)->setModel(UsersModel::class, [7]));

        $response = $this->postJson('/api/_test/missing-record')->assertStatus(404)->assertJsonPath('message', "This record wasn't found, or it isn't at your location.");
        $this->assertStringNotContainsString('UsersModel', $response->getContent());
        // a route that does not exist keeps Laravel's own 404
        $this->getJson('/api/no-such-route')->assertStatus(404)->assertJsonMissing(['message' => "This record wasn't found, or it isn't at your location."]);
    }
}
