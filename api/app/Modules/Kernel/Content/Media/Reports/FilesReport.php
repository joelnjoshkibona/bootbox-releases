<?php

namespace App\Modules\Kernel\Content\Media\Reports;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Reports\Report;
use Illuminate\Database\Eloquent\Builder;

/**
 * The organization's files: one row per file with its kind, size, who uploaded it and when. Its quick tabs are
 * the kinds in a fixed order and its sorts are declared. The Reports module's own example of a report a
 * module ships.
 */
class FilesReport extends Report
{
    public const KINDS = ['Image', 'PDF', 'Sheet', 'Video', 'Document'];

    public function key(): string
    {
        return 'files';
    }

    public function name(): string
    {
        return 'Files';
    }

    public function description(): string
    {
        return __('Every file uploaded in the organization, with its kind, size and who uploaded it.');
    }

    public function module(): string
    {
        return MediaModel::MODULE;
    }

    public function source(): Builder
    {
        $m = MediaModel::TABLE;
        $u = UsersModel::TABLE;
        // The same kinds as the Media list's Type filter (MediaListService::TYPE_MIME).
        $kind = "CASE WHEN {$m}.mime_type LIKE 'image/%' THEN 'Image'"
            ." WHEN {$m}.mime_type = 'application/pdf' THEN 'PDF'"
            ." WHEN {$m}.mime_type = 'text/csv' OR {$m}.mime_type = 'application/vnd.ms-excel' OR {$m}.mime_type LIKE 'application/vnd.openxmlformats-officedocument.spreadsheetml%' THEN 'Sheet'"
            ." WHEN {$m}.mime_type LIKE 'video/%' THEN 'Video'"
            ." ELSE 'Document' END";

        return MediaModel::query()
            ->leftJoin($u, "{$u}.id", '=', "{$m}.created_by_id")
            ->select(["{$m}.id", "{$m}.original_name as name", "{$m}.extension", "{$m}.size", "{$m}.created_at as uploaded_at", "{$u}.name as uploaded_by"])
            ->selectRaw("{$kind} as kind");
    }

    public function fields(): array
    {
        return [
            ['key' => 'name', 'label' => 'File', 'type' => 'text'],
            ['key' => 'kind', 'label' => 'Kind', 'type' => 'text', 'group' => true],
            ['key' => 'extension', 'label' => 'Extension', 'type' => 'text', 'group' => true],
            ['key' => 'size', 'label' => 'Size (bytes)', 'type' => 'number', 'agg' => 'sum'],
            ['key' => 'uploaded_by', 'label' => 'Uploaded by', 'type' => 'text', 'group' => true],
            ['key' => 'uploaded_at', 'label' => 'Uploaded', 'type' => 'date', 'group' => true],
        ];
    }

    public function quick(): array
    {
        return ['key' => 'kind', 'values' => self::KINDS];
    }

    public function sorts(): array
    {
        return [
            ['value' => 'uploaded_at', 'label' => 'Uploaded'],
            ['value' => 'size', 'label' => 'Size'],
            ['value' => 'name', 'label' => 'File'],
        ];
    }
}
