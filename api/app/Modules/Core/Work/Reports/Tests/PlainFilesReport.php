<?php

namespace App\Modules\Core\Work\Reports\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Reports\Report;
use Illuminate\Database\Eloquent\Builder;

/** A test report that declares no quick tabs and no sorts, so it gets the viewer's defaults. */
class PlainFilesReport extends Report
{
    public function key(): string
    {
        return 'plain-files';
    }

    public function name(): string
    {
        return 'Plain files';
    }

    public function module(): string
    {
        return MediaModel::MODULE;
    }

    public function source(): Builder
    {
        return MediaModel::query()->select(['id', 'original_name as name', 'size', 'created_at as uploaded_at']);
    }

    public function fields(): array
    {
        return [
            ['key' => 'name', 'label' => 'File', 'type' => 'text'],
            ['key' => 'size', 'label' => 'Size', 'type' => 'number'],
            ['key' => 'uploaded_at', 'label' => 'Uploaded', 'type' => 'date'],
        ];
    }
}
