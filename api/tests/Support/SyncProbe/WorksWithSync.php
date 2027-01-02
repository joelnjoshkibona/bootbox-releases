<?php

namespace Tests\Support\SyncProbe;

use App\Modules\Core\Offline\Sync\Services\SyncModules;
use App\Platform\Support\Helpers;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/** Makes the probe module ProbeNotes (a name no product uses) syncable for a test: its table, its permissions and its sync entry. */
trait WorksWithSync
{
    protected function setUpSync(array $keep = [], array $reference = []): void
    {
        $this->createTestTable('probe_notes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id')->nullable();
            $t->unsignedBigInteger('location_id')->nullable();
            $t->string('name', 50);
            $t->unsignedBigInteger('parent_id')->nullable(); // another note it points at (a delivery's supplier)
            $t->unsignedInteger('version')->default(1);
            $t->unsignedBigInteger('created_by_id')->nullable();
            $t->unsignedBigInteger('updated_by_id')->nullable();
            $t->timestamps(6);
            $t->softDeletes();
            $t->uuid()->default(DB::raw(Helpers::getDefaultUuidByDriver()))->unique();
        });
        foreach (['list', 'create', 'edit', 'delete'] as $action) {
            Helpers::savePermission(['name' => "ProbeNotes.{$action}", 'title' => "ProbeNotes {$action}", 'module' => 'ProbeNotes']);
        }
        $this->syncNotes($keep, $reference);
    }

    /** The probe's sync entry: what it keeps, and what it points at (reference data, read-only on the phone). */
    protected function syncNotes(array $keep = [], array $reference = [], array $formContext = []): void
    {
        SyncModules::fake(['ProbeNotes' => ['key' => 'ProbeNotes', 'model' => ProbeNotesModel::class, 'create' => ProbeNotesCreateService::class, 'edit' => ProbeNotesEditService::class, 'delete' => ProbeNotesDeleteService::class, 'keep' => $keep, 'reference' => $reference, 'form_context' => $formContext]]);
    }

    protected function tearDownSync(): void
    {
        SyncModules::fake(null);
    }
}
