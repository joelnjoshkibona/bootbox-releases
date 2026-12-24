<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Seeders;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Seeder;

/** The owner's two delegations to Omari in the demo organization: one now, for every request type, and one in the past. */
class ApprovalDelegationsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $amina = UsersModel::query()->where('email', DemoSeeder::AMINA)->first();
        $omari = UsersModel::query()->where('email', DemoSeeder::OMARI)->first();
        if (! $amina || ! $omari || ApprovalDelegationsModel::query()->where('delegator_user_id', $amina->id)->exists()) {
            return;
        }

        ApprovalDelegationsModel::query()->create([
            'delegator_user_id' => $amina->id, 'delegate_user_id' => $omari->id,
            'valid_from' => now()->subDay()->toDateString(), 'valid_to' => now()->addDays(4)->toDateString(),
            'reason' => 'Trip to Arusha', 'status' => ApprovalDelegationsModel::STATUS_ACTIVE, 'created_by_id' => $amina->id,
        ]);
        ApprovalDelegationsModel::query()->create([
            'delegator_user_id' => $amina->id, 'delegate_user_id' => $omari->id,
            'valid_from' => now()->subDays(52)->toDateString(), 'valid_to' => now()->subDays(45)->toDateString(),
            'reason' => 'Family wedding in Moshi', 'status' => ApprovalDelegationsModel::STATUS_ACTIVE, 'created_by_id' => $amina->id,
        ]);
    }
}
