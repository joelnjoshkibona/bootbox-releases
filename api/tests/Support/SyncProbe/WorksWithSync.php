<?php

namespace Tests\Support\SyncProbe;

use App\Modules\Core\Offline\Sync\Services\SyncModules;
use App\Platform\Support\Helpers;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/** Makes the probe Notes module syncable for a test: its table, its permissions and its sync entry. */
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
            Helpers::savePermission(['name' => "Notes.{$action}", 'title' => "Notes {$action}", 'module' => 'Notes']);
        }
        $this->syncNotes($keep, $reference);
    }

    /** The probe Notes' sync entry: what it keeps, and what it points at (reference data, read-only on the phone). */
    protected function syncNotes(array $keep = [], array $reference = [], array $formContext = []): void
    {
        SyncModules::fake(['Notes' => ['key' => 'Notes', 'model' => NotesModel::class, 'create' => NotesCreateService::class, 'edit' => NotesEditService::class, 'delete' => NotesDeleteService::class, 'keep' => $keep, 'reference' => $reference, 'form_context' => $formContext]]);
    }

    protected function tearDownSync(): void
    {
        SyncModules::fake(null);
    }
}
