<?php

namespace App\Modules\Core\Work\Reports\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Reports\Report;

/** A test report whose rows are worked out in code (Report::rows()), counting how often they are. */
class ComputedFilesReport extends Report
{
    public static int $worked = 0;

    public function key(): string
    {
        return 'computed-files';
    }

    public function name(): string
    {
        return 'Computed files';
    }

    public function module(): string
    {
        return MediaModel::MODULE;
    }

    public function rows(): iterable
    {
        self::$worked++;
        foreach (MediaModel::query()->orderBy('id')->get() as $m) {
            yield [
                'id' => $m->id, 'name' => $m->original_name, 'kind' => str_starts_with((string) $m->mime_type, 'image/') ? 'Image' : 'Other',
                'kb' => $m->size / 1000, 'uploaded_at' => $m->created_at,
            ];
        }
    }

    public function fields(): array
    {
        return [
            ['key' => 'name', 'label' => 'File', 'type' => 'text'],
            ['key' => 'kind', 'label' => 'Kind', 'type' => 'text', 'group' => true],
            ['key' => 'kb', 'label' => 'Size (kB)', 'type' => 'number', 'agg' => 'sum'],
            ['key' => 'uploaded_at', 'label' => 'Uploaded', 'type' => 'date', 'group' => true],
        ];
    }

    public function quick(): string
    {
        return 'kind';
    }

    public function view(): array
    {
        return ['cols' => ['name', 'kb'], 'pinned' => ['name'], 'chart' => ['type' => 'pie', 'x' => 'kind', 'ys' => [['key' => 'kb', 'agg' => 'sum']]]];
    }
}
