<?php

namespace App\Modules\Kernel\System\WorkflowStatuses;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Platform\Support\ApplicationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A workflow's statuses for the current organization, cached for the request and busted on save. An organization
 * that has none of a code yet gets it from the declared defaults on first read, so a new organization, and a code a
 * later migration adds, need no seeder run.
 */
class WorkflowStatuses
{
    /** @var array<string, Collection> */
    private array $cache = [];

    /** @return Collection<int, WorkflowStatusesModel> in sort_order */
    public function rows(string $workflow): Collection
    {
        $org = CurrentOrganization::instance()->id();

        return $this->cache["{$workflow}:{$org}"] ??= $this->load($workflow, $org);
    }

    public function id(string $workflow, string $code): int
    {
        return $this->rows($workflow)->firstWhere('code', $code)?->id
            ?? throw new ApplicationException("Unknown {$workflow} status '{$code}'", ['code' => ["Unknown {$workflow} status '{$code}'"]]);
    }

    public function code(string $workflow, ?int $id): ?string
    {
        return $id === null ? null : $this->rows($workflow)->firstWhere('id', $id)?->code;
    }

    /** Labels (in every language), tones and order back to the declared defaults; codes never change, because code compares them. */
    public function reset(string $workflow): Collection
    {
        foreach (WorkflowRegistry::get($workflow)['statuses'] as $default) {
            $row = WorkflowStatusesModel::of($workflow)->where('code', $default['code'])->first();
            $row?->update(array_intersect_key($default, array_flip(['label', 'tone', 'sort_order'])) + ['labels' => WorkflowRegistry::others($default) ?: null]);
        }
        $this->forget($workflow);

        return $this->rows($workflow);
    }

    public function forget(string $workflow): void
    {
        foreach (array_keys($this->cache) as $key) {
            if (str_starts_with($key, "{$workflow}:")) {
                unset($this->cache[$key]);
            }
        }
    }

    private function load(string $workflow, ?int $org): Collection
    {
        $defaults = WorkflowRegistry::get($workflow)['statuses'];
        if ($org !== null) {
            $have = WorkflowStatusesModel::of($workflow)->pluck('code')->all();
            $now = now();
            $missing = [];
            foreach ($defaults as $default) {
                if (! in_array($default['code'], $have, true)) {
                    $missing[] = [
                        'organization_id' => $org,
                        'code' => $default['code'],
                        'label' => $default['label'],
                        'labels' => ($labels = WorkflowRegistry::others($default)) ? json_encode($labels, JSON_UNESCAPED_UNICODE) : null,
                        'tone' => $default['tone'] ?? 'muted',
                        'sort_order' => $default['sort_order'] ?? 0,
                        'is_terminal' => $default['is_terminal'] ?? false,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
            // A page asks for a new organization's statuses several times at once (the list's filters, the pills, the
            // form); the first request to insert a code wins and the others skip it, so none of them fails on the key.
            if ($missing !== []) {
                DB::table(WorkflowRegistry::get($workflow)['table'])->insertOrIgnore($missing);
            }
        }

        return WorkflowStatusesModel::of($workflow)->orderBy('sort_order')->orderBy('id')->get();
    }
}
