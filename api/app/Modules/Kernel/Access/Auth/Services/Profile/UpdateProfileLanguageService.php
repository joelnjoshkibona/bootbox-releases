<?php

namespace App\Modules\Kernel\Access\Auth\Services\Profile;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BaseService;
use App\Platform\Support\Languages;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * The signed-in user's language: one of the product's languages, or none (then their browser's, else the
 * organization's). The web and phone apps save it when the user picks one, so both speak it, and so does mail to them.
 */
class UpdateProfileLanguageService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return ['language' => ['present', 'nullable', 'string', Rule::in(Languages::codes())]];
    }

    protected function process(array $valid, array $params): array
    {
        /** @var UsersModel $user */
        $user = Auth::user();
        $user->update(['language' => $valid['language']]);

        return ['language' => $user->language];
    }
}
