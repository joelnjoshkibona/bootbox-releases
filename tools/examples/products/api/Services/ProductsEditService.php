<?php

namespace App\Modules\Custom\Work\Products\Services;

use App\Modules\Custom\Work\Products\ProductsModel;
use App\Platform\Services\BaseService;

class ProductsEditService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        $id = ProductsModel::applyRecordScope(ProductsModel::query())->where('uuid', $params['uuid'] ?? '')->value('id');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:160', "unique_in_org:products,name,{$id}"],
            'sku' => ['sometimes', 'nullable', 'string', 'max:40'],
            'price' => ['sometimes', 'required', 'numeric'],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        $record = ($params['query'] ?? ProductsModel::applyRecordScope(ProductsModel::query()))->where('uuid', $params['uuid'])->firstOrFail();
        unset($valid['uuid'], $valid['query']); // route params, not columns
        $this->refuseLockedEdit($record); // not in a locked status (approved, paid)
        [$valid, $lines] = $this->splitDocumentLines(ProductsModel::class, $valid); // none unless the model has lines
        $this->saveDocumentLines($record, $lines); // before the header: its lock is the status it had
        $record->update($valid + ['updated_by_id' => $this->user()]);

        return $this->ok($record->fresh(), 'Record updated successfully');
    }
}
