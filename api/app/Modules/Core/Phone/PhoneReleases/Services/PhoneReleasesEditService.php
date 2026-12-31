<?php

namespace App\Modules\Core\Phone\PhoneReleases\Services;

use App\Modules\Core\Phone\PhoneReleaseChangelogEntries\PhoneReleaseChangelogEntriesModel;
use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Modules\Kernel\Content\Media\Services\MediaService;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PhoneReleasesEditService
{
    /**
     * @param  array  $data  Request data
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). A uuid that
     *                               exists but doesn't match the scope naturally 404s here — no
     *                               separate ownership check needed. Defaults to a fresh, unscoped
     *                               query when omitted.
     */
    public function execute(array $data, array $params, ?Builder $query = null)
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = ($query ?? PhoneReleasesModel::query())->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, __('Record not found'));
            }
            $inlineData = [];

            // Standard field validation first, changelog_entries second --
            // same rationale as app(PhoneReleasesCreateService::class)->execute(): a
            // blank-form submission should report the standard "Version is
            // required" error, not a changelog-entries error that happens to
            // get checked first.
            $validData = $this->validateData($data, $model);
            $inlineData['changelog_entries'] = $this->validateChangelogEntries($data);
            // File re-uploads arrive out-of-band via $request->file('apk_file')/
            // ('ota_file') -- see PhoneReleasesController::editPhoneReleases(),
            // which mirrors PhoneReleasesCreateService's convention exactly (the
            // frontend's FormData field names are 'apk_file'/'ota_file' too, never
            // 'apk_media_id'/'ota_media_id'). Route them into $validData here so
            // beforeUpdate() below can treat them like any other validated field;
            // without this, a real reupload is silently dropped because $data
            // never actually carries an 'apk_media_id'/'ota_media_id' key.
            $validData['apk_media_id'] = $params['apk_file'] ?? null;
            $validData['ota_media_id'] = $params['ota_file'] ?? null;
            $result = $this->process($validData, $validParams, $model, $inlineData);
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();
            // Route field-keyed data (e.g. the changelog_entries checks below)
            // through validationError() so *Form.vue's :error="errors.xxx"
            // bindings actually render it inline -- same fix
            // PhoneReleasesCreateService already applies, see its execute()
            // docblock for the full rationale. Falls back to a plain
            // message-only error when $data is empty/not field-keyed.
            $fieldErrors = $e->getData();
            if (is_array($fieldErrors) && ! empty($fieldErrors)) {
                return Helpers::validationError($fieldErrors, $e->getMessage());
            }

            return Helpers::error($e->getMessage(), 422, $fieldErrors);
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateData(array $data, $model): array
    {
        return validator(
            $data,
            // version/version_code keep the semver-format + positive-build-number
            // rules from PhoneReleasesCreateService; the `unique:...,{$model->id}`
            // third param excludes this record's own row so re-saving an
            // unchanged version/version_code doesn't self-collide.
            ['version' => ['required', 'string', 'max:50', "regex:/^\d+\.\d+\.\d+$/", "unique:phone_releases,version,{$model->id}"],
                'version_code' => ['required', 'integer', 'min:1', "unique:phone_releases,version_code,{$model->id}"],
                'apk_media_id' => ['nullable', 'file'],
                'ota_media_id' => ['nullable', 'file'],
                'is_active' => ['required', 'boolean'],
                'is_mandatory' => ['required', 'boolean']],
            []
        )->validate();
    }

    /**
     * Same JSON-string-or-native-array acceptance and "at least one entry,
     * valid type" enforcement as
     * app(PhoneReleasesCreateService::class)->validateChangelogEntries() -- see that
     * method's docblock for why both forms are accepted. A row carrying its
     * own `uuid` (from a previously-saved entry) is preserved for process()'s
     * sync step below; new rows simply omit it.
     *
     * @return array<int, array{uuid?: string, type: string, description: string}>
     */
    protected function validateChangelogEntries(array $data): array
    {
        $raw = $data['changelog_entries'] ?? null;
        $entries = match (true) {
            is_array($raw) => $raw,
            is_string($raw) => json_decode($raw, true),
            default => null,
        };

        if (! is_array($entries) || empty($entries)) {
            throw new ApplicationException(
                __('At least one changelog entry is required'),
                ['changelog_entries' => __('At least one changelog entry is required')]
            );
        }

        foreach ($entries as $i => $entry) {
            $type = $entry['type'] ?? null;
            $description = $entry['description'] ?? null;

            if (! in_array($type, PhoneReleasesModel::CHANGELOG_ENTRY_TYPES, true)) {
                throw new ApplicationException(
                    __('Changelog entry #:number has an invalid type', ['number' => $i]),
                    ['changelog_entries' => __('Changelog entry #:number has an invalid type', ['number' => $i])]
                );
            }
            if (! is_string($description) || trim($description) === '') {
                throw new ApplicationException(
                    __('Changelog entry #:number needs a description', ['number' => $i]),
                    ['changelog_entries' => __('Changelog entry #:number needs a description', ['number' => $i])]
                );
            }
        }

        return array_values($entries);
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:phone_releases,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in phone_releases.',
            ]
        )->validate();
    }

    public function process(array $validData, array $validParams, PhoneReleasesModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('PhoneReleases not found.');
        }
        $data = $this->beforeUpdate($validData, $validParams, $model);
        $model->update($data);

        $this->syncChangelogEntries($model, $inlineData['changelog_entries'] ?? []);

        $data = $this->afterUpdate($data, $validParams, $model->fresh(['changelogEntries']));

        return Helpers::success($data, 'Record updated successfully');
    }

    /**
     * Delete rows missing from the incoming set, updateOrCreate by uuid for
     * rows that carry one, create fresh rows for the rest -- the standard
     * inline_items edit-sync shape (generator-mechanisms.md), hand-spliced
     * here since this file predates the inline_items config and has no
     * generator-region protection to safely regenerate through.
     */
    protected function syncChangelogEntries(PhoneReleasesModel $model, array $entries): void
    {
        $incomingUuids = collect($entries)->pluck('uuid')->filter()->values()->all();

        // forceDelete, not delete -- these rows have no independent
        // lifecycle (same rationale as PhoneReleasesDeleteService's cascade),
        // so a soft-delete would leave a "removed" entry physically in the
        // table, silently confusing anything that queries it directly.
        PhoneReleaseChangelogEntriesModel::where('phone_release_id', $model->id)
            ->whereNotIn('uuid', $incomingUuids)
            ->forceDelete();

        foreach ($entries as $entry) {
            $uuid = $entry['uuid'] ?? null;
            $fields = [
                'phone_release_id' => $model->id,
                'type' => $entry['type'],
                'description' => $entry['description'],
            ];

            if ($uuid) {
                PhoneReleaseChangelogEntriesModel::updateOrCreate(
                    ['uuid' => $uuid],
                    array_merge($fields, ['updated_by_id' => Auth::id()])
                );
            } else {
                PhoneReleaseChangelogEntriesModel::create(
                    array_merge($fields, ['created_by_id' => Auth::id()])
                );
            }
        }
    }

    public function beforeUpdate($validData, array $validParams, PhoneReleasesModel $model)
    {
        // Before Update
        $validData['updated_by_id'] = Auth::id();

        // APK re-upload: only touches media when a new file was actually sent
        // on this request (unset otherwise, so $model->update() leaves the
        // existing apk_media_id untouched). When a new file IS provided, the
        // old media row is deleted only after the new one uploads successfully
        // — deletion failures are logged/swallowed rather than failing the
        // whole edit, since the new file is already saved by that point.
        if (($validData['apk_media_id'] ?? null) instanceof UploadedFile) {
            $apkFile = $validData['apk_media_id'];
            if ($apkFile->getClientOriginalExtension() !== 'apk') {
                throw new ApplicationException(__('APK file must have .apk extension'));
            }

            $oldApkMediaId = $model->apk_media_id;
            $validData['apk_media_id'] = app(MediaService::class)->createFile($apkFile, Auth::id());

            if ($oldApkMediaId) {
                try {
                    app(MediaService::class)->deleteFile($oldApkMediaId, [['phone_releases', $model->id]]);
                } catch (\Exception $e) {
                    // Log but don't fail — new file is already saved
                }
            }
        } else {
            unset($validData['apk_media_id']);
        }

        // OTA re-upload: same "only when provided" + "delete old after new
        // upload succeeds" behavior as APK above.
        if (($validData['ota_media_id'] ?? null) instanceof UploadedFile) {
            $otaFile = $validData['ota_media_id'];
            if ($otaFile->getClientOriginalExtension() !== 'zip') {
                throw new ApplicationException(__('OTA file must have .zip extension'));
            }

            $oldOtaMediaId = $model->ota_media_id;
            $validData['ota_media_id'] = app(MediaService::class)->createFile($otaFile, Auth::id());

            if ($oldOtaMediaId) {
                try {
                    app(MediaService::class)->deleteFile($oldOtaMediaId, [['phone_releases', $model->id]]);
                } catch (\Exception $e) {
                    // Log but don't fail
                }
            }
        } else {
            unset($validData['ota_media_id']);
        }

        // No custom field processing
        return $validData;
    }

    public function afterUpdate($data, array $validParams, PhoneReleasesModel $model): PhoneReleasesModel
    {
        // After Update
        // No custom field processing
        return $model;
    }
}
