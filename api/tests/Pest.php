<?php

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Pest bootstrap
|--------------------------------------------------------------------------
| Every test (Pest or PHPUnit class style) boots the same TestCase: the migrated and seeded
| two-connection database (see tests/TestCase.php). The suite runs on SQLite by default.
*/

pest()->extend(TestCase::class)->in('Feature', 'Unit');
