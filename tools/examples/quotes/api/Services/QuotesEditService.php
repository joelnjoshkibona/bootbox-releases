<?php

namespace App\Modules\Custom\Work\Quotes\Services;

use App\Modules\Custom\Work\Quotes\QuotesModel;
use App\Platform\Services\BaseService;

class QuotesEditService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        $id = QuotesModel::applyRecordScope(QuotesModel::query())->where('uuid', $params['uuid'] ?? '')->value('id');

        return [
            'customer' => ['sometimes', 'required', 'string', 'max:160'],
            'quote_status_id' => ['sometimes', 'required', 'integer', 'exists_in_org:quote_statuses,id'], // a status from the organization's own table
            'valid_until' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            ...$this->lineRules([ // the quote's lines
                'item_id' => ['required', 'integer', 'exists_in_org:products,id'],
                'qty' => ['required', 'numeric', 'gt:0'],
                'price' => ['required', 'numeric', 'min:0'],
                'disc' => ['nullable', 'numeric', 'min:0', 'max:100'],
                'vat' => ['nullable', 'numeric', 'min:0', 'max:100'],
            ], false),
            'total' => ['nullable', 'numeric'], // the total the user saw: a cent off is a 409
        ];
    }

    protected function process(array $valid, array $params): array
    {
        $record = ($params['query'] ?? QuotesModel::applyRecordScope(QuotesModel::query()))->where('uuid', $params['uuid'])->firstOrFail();
        unset($valid['uuid'], $valid['query']); // route params, not columns
        $this->refuseLockedEdit($record); // not in a locked status (approved, paid)
        [$valid, $lines] = $this->splitDocumentLines(QuotesModel::class, $valid); // none unless the model has lines
        $this->saveDocumentLines($record, $lines); // before the header: its lock is the status it had
        $record->update($valid + ['updated_by_id' => $this->user()]);

        return $this->ok($record->fresh(), 'Record updated successfully');
    }
}
