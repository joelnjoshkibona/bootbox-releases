<?php

namespace App\Modules\Kernel\Organizations\Organizations\Services;

use App\Modules\Kernel\Organizations\Organizations\Organizations;

/** GET /organizations/slug-available?slug= */
class OrganizationSlugAvailableService
{
    public function execute(array $data): array
    {
        return $this->process($data);
    }

    public function process(array $data): array
    {
        $validData = validator($data, ['slug' => 'required|string|max:100'])->validate();

        return ['available' => Organizations::slugAvailable($validData['slug'])];
    }
}
