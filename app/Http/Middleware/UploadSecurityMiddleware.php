<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defense-in-depth for every multipart upload (runs before controller validation):
 * - Real byte-sniffed MIME (finfo) must be on the image/PDF/video allow-list.
 * - Executable / markup extensions anywhere in the client filename are blocked ("x.php.jpg").
 * - Embedded PHP open tags in the file head are rejected (polyglot JPEG/PDF payloads).
 * Stored object keys are always UUID-based (see R2MediaService), so client filenames never
 * reach the storage path (no ../ traversal).
 */
class UploadSecurityMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $files = Arr::dot($request->allFiles());
        if ($files === []) {
            return $next($request);
        }

        $errors = [];
        foreach ($files as $field => $file) {
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                continue; // Laravel validation reports broken/partial uploads with field-level messages
            }

            if (($reason = self::rejectionReason($file, $request)) !== null) {
                $errors[$field] = 'Upload rejected: ' . $reason;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $next($request);
    }

    public static function rejectionReason(UploadedFile $file, ?Request $request = null): ?string
    {
        $blocked = (array) config('security.uploads.blocked_extensions', []);
        $clientName = strtolower(basename(str_replace('\\', '/', (string) $file->getClientOriginalName())));
        $segments = array_slice(explode('.', $clientName), 1);
        foreach ($segments as $segment) {
            if (in_array(trim($segment), $blocked, true)) {
                return 'executable or script file types are not allowed.';
            }
        }

        $head = '';
        $path = $file->getRealPath();
        if ($path && is_file($path) && ($handle = @fopen($path, 'rb'))) {
            $head = (string) fread($handle, 8192);
            fclose($handle);
        } elseif (method_exists($file, 'getContent')) {
            try {
                $head = substr((string) $file->getContent(), 0, 8192);
            } catch (\Throwable) {
                $head = '';
            }
        }

        $mime = strtolower((string) $file->getMimeType());
        if ($head !== '' && class_exists(\finfo::class)) {
            $sniffed = (new \finfo(FILEINFO_MIME_TYPE))->buffer($head);
            if (is_string($sniffed) && $sniffed !== '') {
                $mime = strtolower($sniffed);
            }
        }

        $isSpreadsheetImportRoute = $request !== null && $request->is(
            'api/telesales/supervisor/import-excel',
            'api/v1/telesales/supervisor/import-excel'
        );

        if ($isSpreadsheetImportRoute) {
            $spreadsheetMimes = [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-excel',
                'application/zip',
                'application/x-zip-compressed',
                'application/x-ole-storage',
                'application/cdfv2',
                'text/csv',
                'text/plain',
                'application/csv',
                'text/xml',
                'application/xml',
                'application/octet-stream',
            ];
            $ext = strtolower(pathinfo($clientName, PATHINFO_EXTENSION));
            if (!in_array($ext, ['xlsx', 'xls', 'csv'], true) || !in_array($mime, $spreadsheetMimes, true)) {
                return 'only XLSX, XLS, and CSV spreadsheet files are accepted.';
            }
        } elseif (!array_key_exists($mime, (array) config('security.uploads.allowed_mimes', []))) {
            return 'only JPG, PNG, WEBP, PDF, MP4 and MOV files are accepted.';
        }

        if ($head !== '' && preg_match('/<\?php|<\?=|<script[\s>]/i', $head)) {
            return 'file content contains embedded script code.';
        }

        return null;
    }

    /**
     * Canonical storage extension derived from the real MIME type (never the client extension).
     */
    public static function canonicalExtension(UploadedFile $file, string $fallback = 'bin'): string
    {
        $map = (array) config('security.uploads.allowed_mimes', []);

        return $map[strtolower((string) $file->getMimeType())] ?? $fallback;
    }
}
