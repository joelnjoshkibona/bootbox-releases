<?php

namespace App\Platform\Http;

use Illuminate\Database\Eloquent\Builder;

/**
 * A module's own picker query, for records whose label is not one column (no `name`, a label built from a relation or
 * from several columns). The module names the class in its module.json, `"select": "OpenTasksSelect"` (relative to
 * the module's namespace, or a full class name); SelectController, the global search and SelectController::labels()
 * then use it, so a product never edits SelectController or SelectTrait.
 *
 * The query returns the module's rows with the label aliased `as name` (and, optionally, a second line `as sub`), and
 * matches `$search` against what the label shows when it is not empty. The usual scoping, filters, exclusions, paging
 * and the current choices' labels are applied on top of it.
 */
interface ModuleSelect
{
    public function query(string $search): Builder;
}
