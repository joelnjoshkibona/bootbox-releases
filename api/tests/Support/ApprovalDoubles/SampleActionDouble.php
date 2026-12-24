<?php

namespace Tests\Support\ApprovalDoubles;

use App\Modules\Core\Approvals\Requests\Engine\ApprovalAction;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Seven sample approval-gated actions for the approval tests: each stands on a location and records which
 * hook ran. A product's real actions implement ApprovalAction the same way and are declared in their module.json.
 */
abstract class SampleActionDouble implements ApprovalAction
{
    /** @var array<int, array{0: string, 1: string, 2: string}> [code, hook, request number] in the order they ran */
    public static array $ran = [];

    /** code (the gated action key) => [name, icon, effect (When approved), subject kind] */
    public const SAMPLES = [
        'Jobs.reopen' => ['Reopen job', 'Undo2', 'The job opens again, and the work it recorded is undone.', 'job'],
        'Budgets.edit' => ['Budget change', 'FilePen', 'The budget is changed or deleted, and the project’s totals are worked out again.', 'budget'],
        'Assets.adjust' => ['Asset adjustment', 'SlidersHorizontal', 'The assets move as asked: from the location picked, or the oldest first.', 'adjust'],
        'Assets.count' => ['Count gap', 'ClipboardCheck', 'The register moves to match the count, and the gap is written down.', 'count'],
        'Claims.create' => ['Claim', 'HandCoins', 'The claim stands. Rejecting it means the money is not paid out.', 'claim'],
        'Assets.transfer' => ['Transfer', 'ArrowLeftRight', 'The assets stay moved. Rejecting it moves them back.', 'transfer'],
        'Visits.confirm' => ['Visit check', 'MapPinCheck', 'The visit is confirmed. Wrong takes it back off the record.', 'visit'],
    ];

    /** @return array<string, class-string<self>> code => class */
    public static function all(): array
    {
        return [
            'Jobs.reopen' => ReopenJobDouble::class,
            'Budgets.edit' => BudgetChangeDouble::class,
            'Assets.adjust' => AssetAdjustmentDouble::class,
            'Assets.count' => CountGapDouble::class,
            'Claims.create' => ClaimDouble::class,
            'Assets.transfer' => TransferDouble::class,
            'Visits.confirm' => VisitCheckDouble::class,
        ];
    }

    abstract public function permission(): string;

    abstract protected function ref(): string;

    public function subjectType(): string
    {
        return self::SAMPLES[$this->permission()][3];
    }

    public function name(): string
    {
        return self::SAMPLES[$this->permission()][0];
    }

    public function requestTypeCode(): string
    {
        return $this->permission();
    }

    public function icon(): string
    {
        return self::SAMPLES[$this->permission()][1];
    }

    public function effect(): string
    {
        return self::SAMPLES[$this->permission()][2];
    }

    public function find(string $id): Model
    {
        return LocationsModel::query()->where('uuid', $id)->firstOrFail();
    }

    public function authorize(Model $subject): void
    {
        abort_unless(Gate::allows('permission', ['Requests.create']), 403);
    }

    public function locationId(Model $subject): ?int
    {
        return (int) $subject->id;
    }

    public function locationName(Model $subject): ?string
    {
        return $subject->name;
    }

    public function label(Model $subject): string
    {
        return $this->ref().' · '.$subject->name;
    }

    public function meta(Model $subject, array $input): array
    {
        return ['label' => $this->label($subject), 'ref' => $this->ref(), 'kind' => $this->subjectType()];
    }

    public function isDuplicate(array $openMeta, array $newMeta): bool
    {
        return ($openMeta['ref'] ?? null) === ($newMeta['ref'] ?? null);
    }

    public function onRequestApproved(RequestsModel $request, ?Model $subject): void
    {
        self::$ran[] = [$this->permission(), 'approved', $request->number];
    }

    public function onRequestRejected(RequestsModel $request, ?Model $subject): void
    {
        self::$ran[] = [$this->permission(), 'rejected', $request->number];
    }
}
