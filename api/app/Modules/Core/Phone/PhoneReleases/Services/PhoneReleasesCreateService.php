<?php

namespace App\Modules\Core\Phone\PhoneReleases\Services;

use App\Modules\Core\Phone\PhoneReleaseChangelogEntries\PhoneReleaseChangelogEntriesModel;
use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Modules\Kernel\Content\Media\Services\MediaService;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use ZipArchive;

class PhoneReleasesCreateService
{
    /**
     * @param  array  $data  Request data (version, version_code, changelog_entries,
     *                       is_mandatory, is_active). changelog_entries is a JSON-encoded string
     *                       (not a native array) -- see validateChangelogEntries()'s docblock.
     * @param  array  $params  Out-of-band file params the controller extracts via
     *                         $request->file() before the JSON-decoded $data is built: 'apk_file'
     *                         (required) and 'ota_file' (optional). Kept separate from $data
     *                         because the APK/OTA presence-and-extension checks below are manual,
     *                         non-Validator checks that need typed UploadedFile access.
     */
    public function execute(array $data, array $params = [])
    {
        DB::beginTransaction();
        try {
            /** @var UploadedFile|null $apkFile */
            $apkFile = $params['apk_file'] ?? null;
            /** @var UploadedFile|null $otaFile */
            $otaFile = $params['ota_file'] ?? null;

            // Standard field validation first, changelog_entries second -- a
            // blank-form submission should report the standard "Version is
            // required" error, not a changelog-entries error that happens to
            // get checked first. validateData() only returns declared rule
            // keys (see this project's CLAUDE.md on Laravel's validate()), so
            // the raw 'changelog_entries' string in $data is simply ignored
            // by it, no unset() needed.
            $validated = $this->validateData($data, $apkFile, $otaFile);
            $changelogEntries = $this->validateChangelogEntries($data);
            $result = $this->process($validated, $apkFile, $otaFile, $changelogEntries);
            DB::commit();

            return Helpers::success($result, __('messages.created', ['resource' => 'Release']), 201);
        } catch (ApplicationException $e) {
            DB::rollBack();
            // ApplicationException's $data is a field=>message map for the
            // manual (non-Validator) checks below (missing/invalid APK or OTA
            // file — Laravel's Validator can't see these since they arrive as
            // $request->file(), not in $data/$rules). Helpers::error() would
            // stuff that map under the response's 'data' key, but every
            // *Form.vue reads field errors from 'errors' (see InputField.vue /
            // FileInputField.vue's :error binding) — route it through
            // Helpers::validationError() instead so it actually renders inline,
            // same as a genuine Validator failure would. Falls back to the
            // plain message-only error when $data is empty (e.g. the
            // "version already exists" / "version code already exists" checks
            // in process(), which aren't tied to one input).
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

    protected function validateData(array $data, ?UploadedFile $apkFile, ?UploadedFile $otaFile): array
    {
        // validator(...)->validate() (not Validator::make()->fails()) so a
        // failure throws Laravel's own ValidationException — Laravel's
        // default JSON exception handler already formats that as
        // {message, errors: {field: [...]}} at 422, matching what every
        // *Form.vue's `response.errors` expects (see
        // app(PhoneReleasesEditService::class)->validateData() for the same pattern
        // already in use one file over). The previous manual
        // Validator::make()/fails()/ApplicationException route put the
        // per-field messages under the response's 'data' key instead of
        // 'errors', so no *Form.vue ever rendered them inline.
        $validated = validator(
            $data,
            [
                'version' => 'required|string|max:50|regex:/^\d+\.\d+\.\d+$/',
                'version_code' => 'required|integer|min:1',
                'is_mandatory' => 'nullable|boolean',
                'is_active' => 'nullable|boolean',
            ]
        )->validate();

        // APK is required. These are manual checks (not Validator rules)
        // because the file arrives out-of-band via $request->file(), not in
        // $data — see execute()'s docblock. Field-keyed $data on each
        // ApplicationException so execute()'s catch block above can surface
        // it as an inline error on the right field (apk_file/ota_file match
        // PhoneReleasesCreateForm.vue's :error="errors.apk_file"/"errors.ota_file").
        if (! $apkFile || ! $apkFile->isValid()) {
            throw new ApplicationException(__('A valid APK file is required'), ['apk_file' => __('A valid APK file is required')]);
        }
        if ($apkFile->getClientOriginalExtension() !== 'apk') {
            throw new ApplicationException(__('APK file must have .apk extension'), ['apk_file' => __('APK file must have .apk extension')]);
        }

        // OTA is optional but must be valid ZIP if provided
        if ($otaFile) {
            if (! $otaFile->isValid()) {
                throw new ApplicationException(__('OTA file is invalid'), ['ota_file' => __('OTA file is invalid')]);
            }
            if ($otaFile->getClientOriginalExtension() !== 'zip') {
                throw new ApplicationException(__('OTA file must be a ZIP archive'), ['ota_file' => __('OTA file must be a ZIP archive')]);
            }
        }

        return $validated;
    }

    /**
     * changelog_entries normally arrives as a JSON-encoded STRING -- both this
     * form and the release-deploy tool submit multipart/form-data (required
     * for the APK/OTA file fields), and appendToFormData()'s
     * `key[][field]=value` bracket serialization for an array-of-objects has no
     * numeric index, so PHP's bracket-array parser reconstructs it per literal
     * key occurrence rather than per row. JSON-encoding one field sidesteps
     * that ambiguity entirely. A plain JSON request body (no files) delivers
     * it as an already-decoded native array instead -- accept both. Enforces
     * "a release can never ship without saying what changed" -- at least one
     * entry, every row's type must be a real
     * PhoneReleasesModel::CHANGELOG_ENTRY_TYPES value.
     *
     * @return array<int, array{type: string, description: string}>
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

    protected function process(array $validated, UploadedFile $apkFile, ?UploadedFile $otaFile, array $changelogEntries): array
    {
        if (PhoneReleasesModel::where('version', $validated['version'])->exists()) {
            throw new ApplicationException(__('A release with this version already exists'));
        }

        if (PhoneReleasesModel::where('version_code', $validated['version_code'])->exists()) {
            throw new ApplicationException(__('A release with this version code already exists'));
        }

        // Upload APK via Media module
        $apkMediaId = app(MediaService::class)->createFile($apkFile, Auth::id());

        // Upload OTA via Media module (optional)
        $otaMediaId = null;
        if ($otaFile) {
            $this->validateZipStructure($otaFile);
            $otaMediaId = app(MediaService::class)->createFile($otaFile, Auth::id());
        }

        $release = PhoneReleasesModel::create([
            'version' => $validated['version'],
            'version_code' => $validated['version_code'],
            'apk_media_id' => $apkMediaId,
            'ota_media_id' => $otaMediaId,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            'is_mandatory' => array_key_exists('is_mandatory', $validated) ? (bool) $validated['is_mandatory'] : false,
            'created_by_id' => Auth::id(),
        ]);

        foreach ($changelogEntries as $entry) {
            PhoneReleaseChangelogEntriesModel::create([
                'phone_release_id' => $release->id,
                'type' => $entry['type'],
                'description' => $entry['description'],
                'created_by_id' => Auth::id(),
            ]);
        }

        $release = $release->fresh(['creator', 'apkMedia', 'otaMedia', 'changelogEntries']);

        return $release->toArray();
    }

    protected function validateZipStructure(UploadedFile $zipFile): void
    {
        $zip = new ZipArchive;
        $result = $zip->open($zipFile->getRealPath());

        if ($result !== true) {
            throw new ApplicationException(__('Could not open OTA ZIP file'));
        }

        $hasEnv = $zip->locateName('.env') !== false;
        $hasVendor = false;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_starts_with($name, 'vendor/')) {
                $hasVendor = true;
                break;
            }
        }

        $zip->close();

        if (! $hasEnv) {
            throw new ApplicationException(__('OTA ZIP must contain a .env file'));
        }

        if (! $hasVendor) {
            throw new ApplicationException(__('OTA ZIP must contain a vendor/ directory'));
        }
    }
}
