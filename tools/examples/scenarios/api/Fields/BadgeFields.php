<?php

namespace App\Modules\Custom\Work\Scenarios\Fields;

use App\Platform\Forms\RecordFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** A user's badge number, on the invite and edit forms and the user's page: B- and up to six digits, one per user. */
class BadgeFields implements RecordFields
{
    public function rules(): array
    {
        return ['badge_number' => ['nullable', 'string', 'regex:/^B-\d{1,6}$/', Rule::unique('users', 'badge_number')->ignore(request()->route('uuid'), 'uuid')]];
    }

    public function resolve(array $valid, ?Model $current): array
    {
        return $valid;
    }

    public function view(Model $model): array
    {
        return ['badge_number' => $model->badge_number];
    }
}
