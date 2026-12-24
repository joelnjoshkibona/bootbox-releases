<?php

namespace App\Modules\Kernel\Organizations\Organizations\Services;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use Illuminate\Validation\ValidationException;

/**
 * PATCH /organization: the organization's name or its address (slug), one at a time. The
 * organization is the root location; a new slug is returned so the client can move to it.
 */
class OrganizationEditService
{
    /** @return array{name: string, slug: string} */
    public function execute(array $data): array
    {
        $keys = array_keys($data);
        if (count($keys) !== 1 || ! in_array($keys[0], ['name', 'slug'], true)) {
            throw ValidationException::withMessages(['name' => [__('Change the name or the address, one at a time.')]]);
        }

        $organization = Organizations::find((int) CurrentOrganization::instance()->id());

        if ($keys[0] === 'name') {
            $valid = validator($data, ['name' => 'required|string|min:2|max:120'])->validate();
            $organization->update(['name' => $valid['name']]);
        } else {
            $valid = validator($data, ['slug' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/']])->validate();
            if ($valid['slug'] !== $organization->slug && ! Organizations::slugAvailable($valid['slug'])) {
                throw ValidationException::withMessages(['slug' => [__('The slug is not available.')]]);
            }
            $organization->update(['slug' => $valid['slug']]);
        }

        $organization->refresh();

        return ['name' => $organization->name, 'slug' => $organization->slug];
    }
}
