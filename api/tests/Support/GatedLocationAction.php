<?php

namespace Tests\Support;

use App\Modules\Core\Approvals\Requests\Engine\ApprovalAction;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** A test double: deactivating a location behind an approval workflow. */
class GatedLocationAction implements ApprovalAction
{
    public const PERMISSION = 'Locations.edit';

    public const CODE = 'DEACTIVATE_LOCATION';

    public function permission(): string
    {
        return self::PERMISSION;
    }

    public function subjectType(): string
    {
        return 'location';
    }

    public function name(): string
    {
        return 'Deactivate a location';
    }

    public function requestTypeCode(): string
    {
        return self::CODE;
    }

    public function icon(): string
    {
        return 'MapPinOff';
    }

    public function effect(): string
    {
        return 'The location is switched off.';
    }

    public function find(string $id): Model
    {
        return LocationsModel::query()->where('uuid', $id)->firstOrFail();
    }

    public function authorize(Model $subject): void
    {
        abort_unless(Gate::allows('permission', [self::PERMISSION]), 403);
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
        return (string) $subject->name;
    }

    public function meta(Model $subject, array $input): array
    {
        return ['label' => $this->label($subject)];
    }

    public function isDuplicate(array $openMeta, array $newMeta): bool
    {
        return true;
    }

    /** @var array<int, array{0: string, 1: string}> [hook, request number] in the order they ran */
    public static array $ran = [];

    public function onRequestApproved(RequestsModel $request, ?Model $subject): void
    {
        self::$ran[] = ['approved', $request->number];
    }

    public function onRequestRejected(RequestsModel $request, ?Model $subject): void
    {
        self::$ran[] = ['rejected', $request->number];
    }
}
