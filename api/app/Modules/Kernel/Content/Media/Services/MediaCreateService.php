<?php

namespace App\Modules\Kernel\Content\Media\Services;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MediaCreateService
{
    /**
     * Allowed file extensions grouped by category.
     * SECURITY: Only these extensions are permitted for upload.
     */
    protected static array $allowedExtensions = [
        // Images
        'jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'bmp', 'ico',
        // Documents
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'rtf', 'csv',
        // Archives
        'zip', 'rar', '7z', 'tar', 'gz',
        // Phone app
        'apk',
        // Media
        'mp3', 'wav', 'ogg', 'mp4', 'webm', 'mov', 'avi',
    ];

    /** The largest file the code accepts, in kilobytes (500 MB); the Max upload size setting may only lower it. */
    protected static int $maxKilobytes = 1024 * 500;

    /**
     * The extensions an upload may have: the code's list, narrowed by the organization's Allowed file types setting
     * (a type the code does not allow is never allowed). A product widens or tightens the code's list by binding a
     * subclass that overrides this or $allowedExtensions.
     *
     * @return list<string>
     */
    protected function allowedExtensions(): array
    {
        $setting = array_filter(array_map(fn ($e) => strtolower(trim($e, " .\t")), explode(',', (string) SettingsModel::getSetting('allowed_file_types', ''))));

        return $setting === [] ? static::$allowedExtensions : array_values(array_intersect(static::$allowedExtensions, $setting));
    }

    /** The largest upload in kilobytes: the Max upload size setting (in MB), never above the code's ceiling. */
    protected function maxKilobytes(): int
    {
        $mb = (int) SettingsModel::getSetting('max_upload_size_mb', 0);

        return $mb > 0 ? min(static::$maxKilobytes, $mb * 1024) : static::$maxKilobytes;
    }

    /**
     * Blocked MIME types that should never be accepted regardless of extension.
     * SECURITY: Prevents execution of server-side scripts and malicious content.
     */
    protected static array $blockedMimeTypes = [
        'application/x-php',
        'application/x-httpd-php',
        'application/x-sh',
        'application/x-csh',
        'application/x-bash',
        'application/x-perl',
        'application/x-python',
        'application/x-ruby',
        'application/java-archive',
        'application/x-executable',
        'application/x-msdos-program',
        'application/x-msdownload',
        'application/bat',
        'application/cmd',
        'application/com',
        'application/hta',
        'text/x-php',
        'text/x-python',
        'text/x-perl',
        'text/x-shellscript',
        'text/html',       // Prevents stored XSS via HTML uploads
        'application/xhtml+xml',
        'application/javascript',
        'text/javascript',
    ];

    /**
     * Blocked file extensions that should never be accepted.
     * SECURITY: Prevents upload of executable/script files.
     */
    protected static array $blockedExtensions = [
        'php', 'php3', 'php4', 'php5', 'phtml', 'phar',
        'exe', 'bat', 'cmd', 'com', 'msi', 'scr', 'ps1',
        'sh', 'bash', 'csh', 'ksh',
        'py', 'pyc', 'pyo', 'rb', 'pl', 'cgi',
        'jar', 'class', 'war',
        'html', 'htm', 'xhtml', 'shtml',
        'js', 'jsx', 'ts', 'tsx', 'mjs',
        'svg',  // SVG can contain embedded JavaScript
        'htaccess', 'htpasswd',
        'env', 'ini', 'conf', 'config',
    ];

    /**
     * @param  array  $data  Request data
     * @param  array  $params  Server-forced field overrides, merged into $validData
     *                         AFTER validateData() runs. Always wins over whatever the client sent
     *                         for the same key, and survives even when this class's own validation
     *                         rules don't declare that column at all (Laravel's validate() only
     *                         returns declared rule keys — a pre-validation merge alone can't
     *                         guarantee that). Used by delegation services to force a parent-scope
     *                         FK; empty for every other caller today.
     */
    public function execute(array $data, array $params = [])
    {
        DB::beginTransaction();
        try {
            $inlineData = [];

            $validData = $this->validateData($data);
            $this->validateFileSecurity($validData['file']);
            if (! empty($params)) {
                $validData = array_merge($validData, $params);
            }
            $result = $this->process($validData, $inlineData);
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Validate upload parameters.
     */
    protected function validateData(array $data): array
    {
        $allowedMimes = implode(',', [
            // Images
            'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/x-icon',
            // Documents
            'application/pdf',
            'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'text/plain', 'text/csv', 'application/rtf',
            // Archives
            'application/zip', 'application/x-rar-compressed', 'application/x-7z-compressed',
            'application/gzip', 'application/x-tar',
            // Phone app
            'application/vnd.android.package-archive',
            // Audio
            'audio/mpeg', 'audio/wav', 'audio/ogg', 'audio/mp3',
            // Video
            'video/mp4', 'video/webm', 'video/quicktime', 'video/x-msvideo',
        ]);

        return validator(
            $data,
            [
                'file' => [
                    'required',
                    'file',
                    'max:'.$this->maxKilobytes(),
                    'mimetypes:'.$allowedMimes,
                ],
            ],
            [
                'file.required' => __('The file field is required.'),
                'file.file' => __('The file must be a valid file.'),
                'file.max' => __('The file can be at most :size MB.', ['size' => intdiv($this->maxKilobytes(), 1024)]),
                'file.mimetypes' => __('This file type is not allowed.'),
            ]
        )->validate();
    }

    /**
     * Additional security validation beyond Laravel's built-in rules.
     * Checks magic bytes, double extensions, blocked patterns, etc.
     *
     * @throws ApplicationException If file fails security checks
     */
    protected function validateFileSecurity(UploadedFile $file): void
    {
        $originalName = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension());
        $mimeType = $file->getMimeType(); // Server-detected, not client-claimed

        // 1. Check blocked extensions
        if (in_array($extension, static::$blockedExtensions)) {
            throw new ApplicationException(
                __('This file type is not allowed for security reasons.'),
                ['file' => __('Files ending in .:extension are not allowed.', ['extension' => $extension])]
            );
        }

        // 2. Check allowed extensions whitelist
        if (! in_array($extension, $this->allowedExtensions())) {
            throw new ApplicationException(
                __('This file type is not supported.'),
                ['file' => __('Files ending in .:extension are not supported.', ['extension' => $extension])]
            );
        }

        // 3. Check blocked MIME types (server-detected)
        if (in_array($mimeType, static::$blockedMimeTypes)) {
            throw new ApplicationException(
                __('This file type is not allowed for security reasons.'),
                ['file' => __('The file content does not match an allowed type.')]
            );
        }

        // 4. Check for double extensions (e.g., "file.php.jpg", "file.exe.txt")
        $nameParts = explode('.', $originalName);
        if (count($nameParts) > 2) {
            // Check if any middle extension is blocked
            foreach (array_slice($nameParts, 1, -1) as $part) {
                if (in_array(strtolower($part), static::$blockedExtensions)) {
                    throw new ApplicationException(
                        __('This file has a suspicious name pattern.'),
                        ['file' => __('Files with double extensions are not permitted.')]
                    );
                }
            }
        }

        // 5. Check for null bytes in filename (path traversal attack)
        if (str_contains($originalName, "\0") || str_contains($originalName, '..')) {
            throw new ApplicationException(
                __('Invalid filename.'),
                ['file' => __('The filename contains invalid characters.')]
            );
        }

        // 6. Verify MIME type matches extension (prevents spoofing)
        $expectedMimeTypes = $this->getExpectedMimeTypes($extension);
        if (! empty($expectedMimeTypes) && ! in_array($mimeType, $expectedMimeTypes)) {
            throw new ApplicationException(
                __('File content does not match its extension.'),
                ['file' => __('The file ends in .:extension, but its content is of another kind.', ['extension' => $extension])]
            );
        }
    }

    /**
     * Get expected MIME types for a given extension.
     * Used to verify the file content matches what the extension claims.
     */
    protected function getExpectedMimeTypes(string $extension): array
    {
        $map = [
            // Images
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'gif' => ['image/gif'],
            'webp' => ['image/webp'],
            'bmp' => ['image/bmp', 'image/x-ms-bmp'],
            'ico' => ['image/x-icon', 'image/vnd.microsoft.icon'],
            // Documents
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'xls' => ['application/vnd.ms-excel'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'ppt' => ['application/vnd.ms-powerpoint'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
            'txt' => ['text/plain'],
            'csv' => ['text/plain', 'text/csv', 'application/csv'],
            'rtf' => ['application/rtf', 'text/rtf'],
            // Archives
            'zip' => ['application/zip', 'application/x-zip-compressed'],
            'rar' => ['application/x-rar-compressed', 'application/vnd.rar'],
            '7z' => ['application/x-7z-compressed'],
            'tar' => ['application/x-tar'],
            'gz' => ['application/gzip', 'application/x-gzip'],
            // Phone app
            'apk' => ['application/vnd.android.package-archive', 'application/zip', 'application/java-archive', 'application/octet-stream'],
            // Audio
            'mp3' => ['audio/mpeg', 'audio/mp3'],
            'wav' => ['audio/wav', 'audio/x-wav'],
            'ogg' => ['audio/ogg', 'video/ogg', 'application/ogg'],
            // Video
            'mp4' => ['video/mp4'],
            'webm' => ['video/webm', 'audio/webm'],
            'mov' => ['video/quicktime'],
            'avi' => ['video/x-msvideo', 'video/avi'],
        ];

        return $map[$extension] ?? [];
    }

    public function process(array $validData, array $inlineData = []): array
    {
        $validData = $this->beforeCreate($validData);
        $model = MediaModel::create($validData);
        $data = $this->afterCreate($validData, $model->fresh());

        return Helpers::success($data, 'File uploaded successfully', 201);
    }

    /**
     * Prepare file data before creation.
     */
    public function beforeCreate($validData)
    {
        /** @var UploadedFile $file */
        $file = $validData['file'];

        // Use server-detected MIME type, NOT client-claimed
        $mimeType = $file->getMimeType();
        $extension = strtolower($file->getClientOriginalExtension());
        $size = $file->getSize();

        // Sanitize original filename — strip path info, special chars
        $originalName = $this->sanitizeFilename($file->getClientOriginalName());

        // Generate unique filename with random prefix (prevents guessing)
        $filename = bin2hex(random_bytes(16)).'.'.$extension;

        // Store file in private storage
        try {
            $disk = MediaModel::diskForNew();
            $filePath = $file->storeAs('media', $filename, $disk);
            if (! $filePath) {
                throw new \Exception('File storage returned false');
            }
        } catch (\Exception $e) {
            throw new ApplicationException(
                __('The file could not be stored: :reason', ['reason' => $e->getMessage()]),
                ['file' => __('File storage failed')]
            );
        }

        // Prepare data for model
        $validData['original_name'] = $originalName;
        $validData['extension'] = $extension;
        $validData['mime_type'] = $mimeType;
        $validData['size'] = $size;
        $validData['file_path'] = $filePath;
        $validData['disk'] = $disk;
        $validData['sha256'] = hash_file('sha256', $file->getRealPath());
        $validData['created_by_id'] = $validData['created_by_id'] ?? Auth::id() ?? UsersModel::SYSTEM;

        unset($validData['file']);

        return $validData;
    }

    /**
     * Sanitize a filename to remove dangerous characters.
     */
    protected function sanitizeFilename(string $filename): string
    {
        // Get just the filename, strip any path components
        $filename = basename($filename);

        // Remove null bytes
        $filename = str_replace("\0", '', $filename);

        // Replace potentially dangerous characters
        $filename = preg_replace('/[^\w\s\-\.\(\)]/', '_', $filename);

        // Collapse multiple underscores/spaces
        $filename = preg_replace('/[_\s]+/', '_', $filename);

        // Limit length
        if (strlen($filename) > 255) {
            $ext = pathinfo($filename, PATHINFO_EXTENSION);
            $name = substr(pathinfo($filename, PATHINFO_FILENAME), 0, 250 - strlen($ext));
            $filename = $name.'.'.$ext;
        }

        return $filename;
    }

    public function afterCreate($validData, MediaModel $model): MediaModel
    {
        return $model;
    }
}
