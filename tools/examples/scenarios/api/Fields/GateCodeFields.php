<?php

namespace App\Modules\Custom\Work\Scenarios\Fields;

use App\Platform\Forms\RecordFields;
use Illuminate\Database\Eloquent\Model;

/** A location's gate code, on its form and its page, kept in capitals. */
class GateCodeFields implements RecordFields
{
    public function rules(): array
    {
        return ['gate_code' => ['nullable', 'string', 'max:10', 'alpha_num']];
    }

    public function resolve(array $valid, ?Model $current): array
    {
        if (isset($valid['gate_code'])) {
            $valid['gate_code'] = strtoupper($valid['gate_code']);
        }

        return $valid;
    }

    public function view(Model $model): array
    {
        return ['gate_code' => $model->gate_code];
    }
}
