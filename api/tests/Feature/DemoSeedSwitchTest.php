<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Tests\TestCase;

/** DEMO_SEED turns the demo organizations off outside testing and production. */
class DemoSeedSwitchTest extends TestCase
{
    public function test_demo_data_follows_the_switch_and_never_seeds_in_testing_or_production(): void
    {
        $this->app['env'] = 'local';
        config(['app.demo_seed' => true]);
        $this->assertTrue(DatabaseSeeder::seedsDemo());

        config(['app.demo_seed' => false]);
        $this->assertFalse(DatabaseSeeder::seedsDemo());

        config(['app.demo_seed' => true]);
        foreach (['testing', 'production'] as $env) {
            $this->app['env'] = $env;
            $this->assertFalse(DatabaseSeeder::seedsDemo());
        }
    }
}
