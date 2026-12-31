<?php

namespace App\Platform\Rules;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * No two records of a table share these columns' values, in the request's organization. Put
 * on the first column; each column's value is the request's, or on an edit the record's own when the request leaves it
 * out. Deleted records count, as the table's unique index counts them. Generated from a spec's
 * `unique: [["item_id", "price_list_id", "order_type"]]`.
 */
final class UniqueTogether implements ValidationRule
{
    /** @var array<string, bool> */
    private static array $scoped = [];

    /** @param  list<string>  $columns */
    public function __construct(private string $table, private array $columns, private array $data, private ?int $ignoreId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $own = $this->ignoreId !== null ? (array) DB::table($this->table)->where('id', $this->ignoreId)->first() : [];
        $query = DB::table($this->table);
        foreach ($this->columns as $column) {
            $v = array_key_exists($column, $this->data) ? $this->data[$column] : ($own[$column] ?? null);
            $v === null ? $query->whereNull($column) : $query->where($column, $v);
        }
        if (self::$scoped[$this->table] ??= Schema::hasColumn($this->table, 'organization_id')) {
            $query->where('organization_id', CurrentOrganization::instance()->id());
        }
        if ($this->ignoreId !== null) {
            $query->where('id', '!=', $this->ignoreId);
        }
        if ($query->exists()) {
            $fail(__('There is already one with this :fields.', ['fields' => implode(', ', array_map(fn ($c) => str_replace('_', ' ', preg_replace('/_id$/', '', $c)), $this->columns))]));
        }
    }
}
