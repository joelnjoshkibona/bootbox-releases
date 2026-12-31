<?php

namespace App\Modules\Kernel\System\Trash;

use App\Modules\Kernel\System\Trash\Services\TrashModuleResolver;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A deleted record kept aside: the copy of a record whose own table cannot carry a deleted mark, with the rows that
 * went with it. It is always "in the trash" (deleted_at is when its record was deleted), so the trash reads it as it
 * reads a soft-deleted record: restore() writes the rows back and drops the copy, forceDelete() drops the copy.
 *
 * @property string $module
 * @property string $model
 * @property string $record_table
 * @property int|null $record_id
 * @property string $uuid
 * @property array<string, mixed> $record
 * @property array<string, list<array<string, mixed>>> $rows what went with it, by table
 */
class TrashKeptModel extends Model
{
    use SoftDeletes;

    protected $table = 'trash_kept';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['record' => 'array', 'rows' => 'array'];

    /**
     * The record and its rows are written back as they were, in one save; if a value it held is taken or something it
     * needs is gone, nothing is written and the reason is given.
     */
    public function restore(): bool
    {
        DB::transaction(function () {
            try {
                DB::table($this->record_table)->insert($this->record);
                foreach ($this->rows as $table => $rows) {
                    foreach (array_chunk($rows, 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
            } catch (UniqueConstraintViolationException) {
                throw new ApplicationException(__('messages.restore_value_taken'));
            } catch (QueryException) {
                throw new ApplicationException(__('messages.restore_needs_missing'));
            }
            $keeper = TrashModuleResolver::aside()[$this->module]['keeper'] ?? null;
            if ($keeper !== null) {
                app($keeper)->back($this->record, $this->rows);
            }
            $this->forceDelete();
        });

        return true;
    }
}
