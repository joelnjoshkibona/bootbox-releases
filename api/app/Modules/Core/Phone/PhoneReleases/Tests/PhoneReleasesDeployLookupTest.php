<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

/**
 * Pins the list-endpoint contract that `blutrixx/nativephp-release`'s
 * `NativePHPDeployment::findExistingReleaseUuid()` relies on to decide
 * whether a release already exists (create) or should be replaced in place
 * (edit): the list endpoint's filter support reads a `filters` key, not
 * `filter` — see `ListServiceTrait::applyListScope()`.
 *
 * Fixtures: `$target` is created FIRST (lowest id) and the rest push it past
 * the list endpoint's default 20-row page (`created_at desc` + id
 * tie-breaker), so a naive "search the first page only" implementation
 * cannot pass test 1 by accident.
 */
class PhoneReleasesDeployLookupTest extends PhoneReleasesTestCase
{
    public function test_filters_version_flat_shape_returns_only_that_release(): void
    {
        $target = $this->createPhoneReleaseFixture(['version' => '5.0.0', 'version_code' => 500000]);
        for ($i = 1; $i <= 21; $i++) {
            $this->createPhoneReleaseFixture(['version' => '7.7.'.$i, 'version_code' => 770000 + $i]);
        }

        $response = $this->getJson('/api/phone-releases/list?'.http_build_query([
            'filters' => ['version' => '5.0.0'],
        ]));

        $response->assertStatus(200);

        $uuids = collect($response->json('data.data'))->pluck('uuid')->all();
        $this->assertSame([$target->uuid], $uuids);
    }
}
