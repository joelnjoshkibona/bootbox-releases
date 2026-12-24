<?php

namespace App\Platform\Support\Export;

use Illuminate\Http\Request;

/**
 * The view an export writes: the list call's own filters (search included) and params (sort, order), plus
 * `scope`, the filter keys that are the list's fixed parent (a details tab's record, a waiting-only list), and
 * the record in the route ({uuid}) for lists whose parent is in the path. Page and per_page are ignored: every row.
 */
final class ExportView
{
    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $params
     * @param  string[]  $scope
     */
    public function __construct(public readonly array $filters, public readonly array $params, public readonly array $scope = [], public readonly ?string $uuid = null) {}

    public static function from(Request $request): self
    {
        $valid = validator($request->all(), [
            'filters' => ['nullable', 'array'],
            'params' => ['nullable', 'array'],
            'params.sort' => ['nullable', 'string', 'max:64'],
            'params.order' => ['nullable', 'string', 'in:asc,desc'],
            'scope' => ['nullable', 'array', 'max:10'],
            'scope.*' => ['string', 'max:64'],
        ])->validate();
        $params = array_intersect_key((array) ($valid['params'] ?? []), array_flip(['sort', 'order']));
        $uuid = $request->route('uuid');

        return new self((array) ($valid['filters'] ?? []), $params, array_values($valid['scope'] ?? []), is_string($uuid) ? $uuid : null);
    }

    /** What the list service's execute() takes. */
    /** @return array{filters: array, params: array, scope: list<string>, uuid: ?string} what a run keeps to make the file later */
    public function toArray(): array
    {
        return ['filters' => $this->filters, 'params' => $this->params, 'scope' => $this->scope, 'uuid' => $this->uuid];
    }

    public static function fromArray(array $a): self
    {
        return new self((array) ($a['filters'] ?? []), (array) ($a['params'] ?? []), array_values((array) ($a['scope'] ?? [])), isset($a['uuid']) ? (string) $a['uuid'] : null);
    }

    public function listData(): array
    {
        return ['filters' => $this->filters, 'params' => $this->params];
    }

    /** True when $key is the list's fixed parent (a details tab) and the request filters on it. */
    public function scoped(string $key): bool
    {
        return in_array($key, $this->scope, true) && array_key_exists($key, $this->filters);
    }

    /** The parent's first uuid (or value) when the list is scoped on $key. */
    public function scopeValue(string $key): ?string
    {
        if (! $this->scoped($key)) {
            return null;
        }
        $f = $this->filters[$key];
        $v = is_array($f) && array_key_exists('value', $f) ? $f['value'] : $f;
        $v = is_array($v) ? ($v[0] ?? null) : $v;

        return is_scalar($v) ? (string) $v : null;
    }

    /** A copy with these params (an export that writes in its own order). */
    public function withParams(array $params): self
    {
        return new self($this->filters, $params, $this->scope, $this->uuid);
    }
}
