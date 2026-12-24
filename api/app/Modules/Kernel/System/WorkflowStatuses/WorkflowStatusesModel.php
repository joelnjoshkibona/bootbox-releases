<?php

namespace App\Modules\Kernel\System\WorkflowStatuses;

use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * One row of a `<workflow>_statuses` table. Each workflow has its own table, declared by the module that owns
 * it; this model reads any of them: `WorkflowStatusesModel::of('task')->get()`. Changes are logged like any record.
 */
class WorkflowStatusesModel extends BaseModel
{
    use BelongsToOrganization;

    public const MODULE = 'WorkflowStatuses';

    /** The fixed set of tones; the theme maps each to its tokens. */
    public const TONES = ['muted', 'info', 'wait', 'warn', 'live', 'ok', 'bad', 'off'];

    protected $casts = ['is_terminal' => 'boolean', 'sort_order' => 'integer', 'labels' => 'array'];

    /** Its words in a language: that language's from `labels`, else the English `label`. */
    public function labelIn(string $locale): string
    {
        $word = $locale === 'en' ? null : ($this->labels[$locale] ?? null);

        return is_string($word) && trim($word) !== '' ? $word : (string) $this->label;
    }

    /** @return list<string> every word it goes by: the English and each other language's */
    public function allLabels(): array
    {
        return array_values(array_filter([(string) $this->label, ...array_map('strval', (array) ($this->labels ?? []))], fn ($w) => $w !== ''));
    }

    /** A query on one workflow's table. */
    public static function of(string $workflow): Builder
    {
        return (new static)->setTable(WorkflowRegistry::get($workflow)['table'])->newQuery();
    }
}
