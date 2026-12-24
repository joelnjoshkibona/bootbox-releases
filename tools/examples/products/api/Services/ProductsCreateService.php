<?php

namespace App\Modules\Custom\Work\Products\Services;

use App\Modules\Custom\Work\Products\ProductsModel;
use App\Platform\Services\BaseService;

/** Only the keys these rules name reach the model. */
class ProductsCreateService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return [
            'name' => ['required', 'string', 'max:160', 'unique_in_org:products,name'],
            'sku' => ['nullable', 'string', 'max:40'],
            'price' => ['required', 'numeric'],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        [$valid, $lines] = $this->splitDocumentLines(ProductsModel::class, $valid); // none unless the model has lines
        $record = ProductsModel::query()->create($valid + ['created_by_id' => $this->user()]);
        $this->saveDocumentLines($record, $lines);

        return $this->ok($record->fresh(), 'Record created successfully', 201);
    }
}
