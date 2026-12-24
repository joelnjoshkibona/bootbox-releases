<?php

namespace App\Modules\Core\Approvals\RequestTypes\Seeders;

use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesCatalog;
use Illuminate\Database\Seeder;

/** The demo organization's approval workflows: the same ones a new organization gets (RequestTypesCatalog). */
class RequestTypesDemoSeeder extends Seeder
{
    public function run(): void
    {
        RequestTypesCatalog::ensure(); // adds only what is missing
    }
}
