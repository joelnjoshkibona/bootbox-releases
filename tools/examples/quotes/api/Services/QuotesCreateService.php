<?php

namespace App\Modules\Custom\Work\Quotes\Services;

use App\Modules\Custom\Work\Quotes\QuotesModel;
use App\Platform\Services\BaseService;

/** Only the keys these rules name reach the model. */
class QuotesCreateService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return [
            'customer' => ['required', 'string', 'max:160'],
            'quote_status_id' => ['nullable', 'integer', 'exists_in_org:quote_statuses,id'], // absent on create = the first status
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
            ...$this->lineRules([ // the quote's lines
                'item_id' => ['required', 'integer', 'exists_in_org:products,id'],
                'qty' => ['required', 'numeric', 'gt:0'],
                'price' => ['required', 'numeric', 'min:0'],
                'disc' => ['nullable', 'numeric', 'min:0', 'max:100'],
                'vat' => ['nullable', 'numeric', 'min:0', 'max:100'],
            ]),
            'total' => ['nullable', 'numeric'], // the total the user saw: a cent off is a 409
        ];
    }

    protected function process(array $valid, array $params): array
    {
        [$valid, $lines] = $this->splitDocumentLines(QuotesModel::class, $valid); // none unless the model has lines
        $record = QuotesModel::query()->create($valid + ['created_by_id' => $this->user()]);
        $this->saveDocumentLines($record, $lines);

        return $this->ok($record->fresh(), 'Record created successfully', 201);
    }
}
