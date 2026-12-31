<?php

namespace App\Platform\Services;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\System\WorkflowStatuses\WorkflowRegistry;
use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\DocumentLines\LineMaths;
use App\Platform\Support\DocumentLines\LineTotalsChangedException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * one service per operation, resolved from the container. execute() runs validateData() then process() in one
 * transaction; process() receives only what validation returned (plus the server-forced $params), so a model never
 * sees a key the rules did not name. A business refusal is an ApplicationException (422 with its data); a duplicate on
 * a unique key is a 422 too; anything else rolls back and is thrown.
 *
 *     final class TasksCreateService extends BaseService
 *     {
 *         public function __construct(private TaskTree $tree) {}
 *
 *         protected function rules(array $data, array $params): array
 *         {
 *             return ['title' => ['required', 'string', 'max:200'], 'parent_id' => ['nullable', 'exists_in_org:tasks,id']];
 *         }
 *
 *         protected function process(array $valid, array $params): array
 *         {
 *             $task = TasksModel::create($valid + ['created_by_id' => $this->user()]);
 *             $this->tree->attach($task);
 *
 *             return $this->ok($task, 'Task created', 201);
 *         }
 *     }
 *
 * A document with lines validates them with lineRules() and saves them with saveLines() inside the same
 * transaction: one form, one save. A line's field error comes back keyed by the line's client id (`lines.{id}.qty`),
 * so the web's DocLines shows it on that line.
 *
 * A product changes a kit service by binding its own class in its own provider:
 * $this->app->bind(UsersCreateService::class, ProductUsersCreateService::class).
 */
abstract class BaseService
{
    /**
     * @param  array  $data  what the client sent
     * @param  array  $params  server-forced values (a parent scope, a route uuid); they win over $data and need no rule
     */
    public function execute(array $data, array $params = []): array
    {
        if (($held = ActionGate::holdsDelete($this, $params)) !== null) {
            return $held; // a delete that waits for approval
        }
        DB::beginTransaction();
        try {
            $valid = $this->validateData($data, $params);
            $held = ActionGate::holdsSave($this, $valid, $params, fn () => $this->recordIn($params), fn () => $this->rules($data, $params), fn (Model $record) => $this->refuseWhatTheSaveWould($record, $valid));
            if ($held !== null) {
                DB::commit(); // nothing is saved but the request it may have become

                return $held;
            }
            $result = ActionGate::within(fn () => $this->process($params ? array_merge($valid, $params) : $valid, $params));
            DB::commit();

            return $result;
        } catch (LineTotalsChangedException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 409, $e->getData());
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (UniqueConstraintViolationException) {
            DB::rollBack();

            return Helpers::error('This record conflicts with an existing one (duplicate value for a unique field or field combination).', 422);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /** The record a child tab's route is about, found among its parent's only; null for any other. */
    private function recordIn(array $params): ?Model
    {
        return ($params['query'] ?? null) instanceof Builder ? (clone $params['query'])->where('uuid', $params['uuid'] ?? '')->first() : null;
    }

    /** What saving would refuse after the rules: a locked record, a document's lines past their status, totals that changed. */
    private function refuseWhatTheSaveWould(Model $record, array $valid): void
    {
        if ($record->exists) {
            $this->refuseLockedEdit($record);
        }
        if (is_array($valid['lines'] ?? null) && defined($record::class.'::LINES')) {
            $this->refuseLinesPastTheirStatus($record);
            if (($record::LINES['kind'] ?? 'sale') !== 'stock') {
                $this->lineTotals(array_values($valid['lines']), (bool) ($record::LINES['prices_include_vat'] ?? false), $valid['total'] ?? null, [], app(LineMaths::class)->vatOf($record, Arr::except($valid, ['lines', 'total'])));
            }
        }
    }

    private function refuseLinesPastTheirStatus(Model $document): void
    {
        $editable = $document::LINES['editable_status'] ?? null;
        if ($editable !== null && $document->exists && ! $document->wasRecentlyCreated && method_exists($document, 'statusCode') && $document->statusCode() !== $editable) {
            $why = __('The lines can be changed only while it is :status.', ['status' => $editable]);
            throw new ApplicationException($why, ['lines' => [$why]]);
        }
    }

    /** The validation rules; the only keys that reach process(). */
    protected function rules(array $data, array $params): array
    {
        return [];
    }

    protected function validateData(array $data, array $params): array
    {
        try {
            return validator($data, $this->rules($data, $params))->validate();
        } catch (ValidationException $e) {
            throw $this->keyLineErrors($e, $data);
        }
    }

    /**
     * the rules of a document's lines. Every line carries a client `id` (kept until the server gives it a uuid) and,
     * once saved, its `uuid`; $fields are the line's own columns and their rules.
     *
     * @param  array<string, mixed>  $fields  e.g. ['item_id' => ['required', 'exists_in_org:items,id'], 'qty' => ['required', 'numeric', 'gt:0']]
     */
    protected function lineRules(array $fields, bool $required = true): array
    {
        $out = [
            // not required: an edit may leave the lines out (a status change), and they stay as they are
            'lines' => [$required ? 'required' : 'sometimes', 'array'],
            'lines.*.id' => ['required', 'string', 'max:64', 'distinct'],
            'lines.*.uuid' => ['nullable', 'string', 'max:64'],
        ];
        foreach ($fields as $field => $rule) {
            $out["lines.*.{$field}"] = $rule;
        }

        return $out;
    }

    /**
     * saves a document's lines with its header, inside execute()'s transaction. A line with a `uuid` updates that
     * line of this header, one without is created, and the header's lines left out are deleted (soft, when the line
     * model uses SoftDeletes). A uuid that is not one of this header's lines refuses the whole save (422, nothing kept).
     *
     * @param  class-string<Model>  $lineModel
     * @param  array<int, array<string, mixed>>  $lines  the validated lines, in the order the user sees them
     * @param  string[]  $columns  the line columns to write
     * @return Collection<int, Model> the saved lines, in that order
     */
    protected function saveLines(Model $header, string $lineModel, string $foreignKey, array $lines, array $columns): Collection
    {
        $existing = $lineModel::query()->where($foreignKey, $header->getKey())->get()->keyBy('uuid');
        $saved = collect();
        foreach (array_values($lines) as $line) {
            $values = Arr::only($line, $columns);
            $uuid = $line['uuid'] ?? null;
            if ($uuid !== null) {
                $model = $existing->get($uuid);
                if (! $model) {
                    throw new ApplicationException(__('A line does not belong to this document. Reload it and try again.'), ['lines' => [(string) $line['id'] => [__('This line is not on this document any more.')]]]);
                }
                $model->update($values);
            } else {
                $model = $lineModel::query()->create($values + [$foreignKey => $header->getKey()]);
            }
            $saved->push($model);
        }
        $keep = $saved->map(fn (Model $m) => $m->getKey())->all();
        $existing->reject(fn (Model $m) => in_array($m->getKey(), $keep, true))->each(fn (Model $m) => $m->delete());

        return $saved;
    }

    /**
     * the document's totals worked out from its lines (LineMaths), prices before VAT or, with $pricesIncludeVat,
     * including it. Save these, never the client's figures. With $claimed (the total the user saw, e.g.
     * `$data['total']`), a difference of a cent or more refuses the save with 409 and the server's totals, so the user
     * sees the right numbers before saving again.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<string, string>  $fields  the line's column for qty, price, disc and vat, when named otherwise
     * @param  string  $vat  how VAT shows: '', 'beside' or 'none' (LineMaths)
     * @return array{lines: int, qty: float, disc: float, net: float, tax: float, total: float}
     */
    protected function lineTotals(array $lines, bool $pricesIncludeVat = false, int|float|string|null $claimed = null, array $fields = [], string $vat = ''): array
    {
        $totals = app(LineMaths::class)->totals($lines, $pricesIncludeVat, $fields, $vat);
        if ($claimed !== null && $claimed !== '' && abs((float) $claimed - $totals['total']) >= 0.005) {
            throw new LineTotalsChangedException(__('The totals changed: check the lines and save again.'), ['totals' => $totals]);
        }

        return $totals;
    }

    /**
     * takes a document's lines (and the total the user saw) out of the validated header, for saveDocumentLines()
     * after the header is saved. A model without lines (HasDocumentLines) gives them back untouched and null.
     *
     * @param  class-string<Model>  $model
     * @return array{0: array, 1: ?array{lines: array, total: mixed, header: array}}
     */
    protected function splitDocumentLines(string $model, array $valid): array
    {
        if (! defined("{$model}::LINES") || ! array_key_exists('lines', $valid)) {
            return [$valid, null];
        }
        $lines = ['lines' => $valid['lines'], 'total' => $valid['total'] ?? null];
        unset($valid['lines'], $valid['total']);
        $lines['header'] = $valid;

        return [$valid, $lines];
    }

    /**
     * A record in a locked status (approved, paid: the workflow's `locked`, else its terminal
     * statuses) is no longer edited, nor deleted; either is refused with the reason. Its actions still run (they are not
     * edits): an action is the way out of a locked status.
     */
    protected function refuseLockedEdit(Model $record): void
    {
        $this->refuseLocked($record, __('It is :status: it is no longer edited.'));
    }

    protected function refuseLockedDelete(Model $record): void
    {
        $this->refuseLocked($record, __('It is :status: it can no longer be deleted.'));
    }

    private function refuseLocked(Model $record, string $because): void
    {
        if (! method_exists($record, 'statusCode') || ! defined($record::class.'::WORKFLOW')) {
            return;
        }
        $code = $record->statusCode();
        if ($code === null || ! in_array($code, WorkflowRegistry::lockedCodes($record::WORKFLOW), true)) {
            return;
        }
        $label = app(WorkflowStatuses::class)->rows($record::WORKFLOW)->firstWhere('code', $code)?->label ?? $code;
        $why = __($because, ['status' => $label]);
        throw new ApplicationException($why, ['status' => [$why]]);
    }

    /**
     * saves the document's lines in the order the user sees them, works out its totals and stores them on it
     * (subtotal, tax, total: the server's figures win; a claimed total a cent off is a 409), all inside execute()'s
     * transaction. Past its editable status (LINES['editable_status']) an edit's lines are refused with the reason.
     * Called after a create's save and before an edit's save (the scaffolded order), which stores the totals.
     */
    protected function saveDocumentLines(Model $document, ?array $lines): void
    {
        if ($lines === null) {
            return;
        }
        $c = $document::LINES;
        $this->refuseLinesPastTheirStatus($document);
        $rows = array_map(fn ($line, $i) => $line + ['position' => $i + 1], array_values($lines['lines']), array_keys(array_values($lines['lines'])));
        $vat = app(LineMaths::class)->vatOf($document, $lines['header'] ?? []);
        if ($vat === LineMaths::NONE && in_array('vat', $c['columns'], true)) {
            $rows = array_map(fn ($line) => ['vat' => 0] + $line, $rows);
        }
        if (($c['discount'] ?? '') === 'amount') {
            $this->refuseDiscountsOverTheirLine($rows);
            $rows = array_map(fn ($line) => ['disc_amount' => true] + $line, $rows);
        }
        $this->saveLines($document, $c['model'], $c['key'], $rows, [...$c['columns'], 'position']);
        if (($c['kind'] ?? 'sale') !== 'stock') { // a stock document has quantities only: no money
            $totals = $this->lineTotals($rows, (bool) ($c['prices_include_vat'] ?? false), $lines['total'], [], $vat);
            $document->forceFill(['subtotal' => $totals['net'], 'tax' => $totals['tax'], 'total' => $totals['total']]);
        }
        // one create or edit is one version. On create the header was just saved (version 1): its totals go in
        // with it, uncounted. On edit the lines come first and the header's own save follows (the scaffolded order): it
        // saves the totals and counts the change once, even a change to the lines alone (the document is marked changed).
        if ($document->wasRecentlyCreated) {
            $document->saveQuietly();
        } else {
            $document->forceFill(['updated_at' => $document->freshTimestamp()]);
        }
    }

    /** A discount of money is never more than its line (the web refuses it too): it would be a line below zero, or a discount the totals ignore. */
    private function refuseDiscountsOverTheirLine(array $rows): void
    {
        $over = array_filter($rows, fn ($line) => (float) ($line['disc'] ?? 0) < 0 || (float) ($line['disc'] ?? 0) - (float) ($line['qty'] ?? 0) * (float) ($line['price'] ?? 0) >= 0.005);
        if ($over !== []) {
            throw ValidationException::withMessages(array_merge(...array_map(fn ($line) => ["lines.{$line['id']}.disc" => __("The discount is between 0 and the line's amount.")], array_values($over))));
        }
    }

    /** `lines.3.qty` becomes `lines.{that line's client id}.qty`, so the error lands on the line the user sees. */
    private function keyLineErrors(ValidationException $e, array $data): ValidationException
    {
        $errors = $e->errors();
        if (! is_array($data['lines'] ?? null) || ! preg_grep('/^lines\.\d+\./', array_keys($errors))) {
            return $e;
        }
        $keyed = [];
        foreach ($errors as $key => $messages) {
            if (preg_match('/^lines\.(\d+)\.(.+)$/', $key, $m) && is_scalar($data['lines'][(int) $m[1]]['id'] ?? null)) {
                $key = 'lines.'.$data['lines'][(int) $m[1]]['id'].'.'.$m[2];
            }
            $keyed[$key] = $messages;
        }

        return ValidationException::withMessages($keyed);
    }

    /** The operation itself, inside the transaction. Returns the response envelope (ok() or Helpers::error()). */
    abstract protected function process(array $valid, array $params): array;

    protected function ok(mixed $data = null, string $message = 'Success', int $code = 200): array
    {
        return Helpers::success($data, $message, $code);
    }

    /** The request's organization (the root location's id), or null outside one. */
    protected function org(): ?int
    {
        return CurrentOrganization::instance()->id();
    }

    protected function user(): ?int
    {
        return Auth::id();
    }
}
