<?php

namespace App\Modules\Core\Approvals\RequestApprovals\Seeders;

use App\Modules\Core\Approvals\RequestApprovals\RequestApprovalsModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class RequestApprovalsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/RequestApprovalsSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        // no permissions. Approvals are written only by the approval engine; the module has no routes.
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            RequestApprovalsModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (RequestApprovalsModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    RequestApprovalsModel::create($record);
                }
            });
        }
    }
}
