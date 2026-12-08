<?php

namespace App\Services;

use App\Http\Middleware\UploadSecurityMiddleware;
use App\Models\Lead;
use App\Models\Project;
use App\Support\CircuitBreaker;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;

class R2MediaService
{
    public const MAX_IMAGE_BYTES = 300 * 1024; // 300 KB strict target
    public const SIGNED_URL_TTL_MINUTES = 20;
    private const GEO_CACHE_TTL_HOURS = 24;
    private const STATIC_MAP_ZOOM = 16;

    private ?string $cachedDisk = null;
    private ?string $cachedDiskConfigSig = null;

    /**
     * Sensitive KYC, cheque, and compliance document columns stored as R2 object keys.
     *
     * @var list<string>
     */
    public const KYC_URL_COLUMNS = [
        'aadhaar_front_r2_url',
        'aadhaar_back_r2_url',
        'pan_front_r2_url',
        'cancelled_cheque_image_r2_url',
        'electricity_bill_pdf_r2_url',
        'vendor_customer_agreement_pdf_r2_url',
        'installation_site_image_r2_url',
        'consumer_signature_image_r2_url',
        'state_subsidy_security_cheque_r2_url',
        'central_subsidy_security_cheque_r2_url',
        'documentator_compiled_pdf_r2_url',
        'notary_document_pdf_r2_url',
    ];

    /**
     * PII & bank cheque slots strictly excluded from GPS Map Camera stamping and lat/long metadata.
     *
     * @var list<string>
     */
    public const CLEAN_DOCUMENT_SLOTS = [
        'aadhaar_front',
        'aadhaar_back',
        'pan_front',
        'cancelled_cheque',
        'cancelled_cheque_image',
        'state_subsidy_security_cheque',
        'central_subsidy_security_cheque',
    ];

    public static function isCleanDocumentSlot(string $slot): bool
    {
        return in_array($slot, self::CLEAN_DOCUMENT_SLOTS, true);
    }

    /**
     * Resolve Cloudflare R2 disk when configured or faked in tests;
     * logs a warning and falls back to the local test disk if R2_ACCESS_KEY_ID is empty offline.
     */
    public function disk(): string
    {
        $r2Config = config('filesystems.disks.r2', []);
        $endpoint = (string) ($r2Config['endpoint'] ?? '');
        $sig = (string) ($r2Config['key'] ?? '') . '|' . $endpoint . '|' . (string) ($r2Config['bucket'] ?? '');

        if ($this->cachedDisk !== null && $this->cachedDiskConfigSig === $sig) {
            return $this->cachedDisk;
        }

        $hasR2Creds = !empty($r2Config['key'])
            && !empty($r2Config['secret'])
            && !empty($r2Config['bucket'])
            && $endpoint !== ''
            && !str_contains($endpoint, '<account_id>');

        if ($hasR2Creds) {
            $this->cachedDiskConfigSig = $sig;
            return $this->cachedDisk = 'r2';
        }

        // Detect Storage::fake('r2') in tests where config remains unpopulated
        try {
            if (Storage::disk('r2')->getAdapter() instanceof \League\Flysystem\Local\LocalFilesystemAdapter) {
                $this->cachedDiskConfigSig = $sig;
                return $this->cachedDisk = 'r2';
            }
        } catch (\Throwable) {
            // Unconfigured R2 disk locally; fall back cleanly below
        }

        Log::warning('Cloudflare R2 credentials (R2_ACCESS_KEY_ID / R2_ENDPOINT) are not configured. Falling back to local test disk (r2_local_fallback).', [
            'app_env' => config('app.env'),
            'has_r2_key' => !empty($r2Config['key']),
            'r2_endpoint' => $endpoint ?: null,
        ]);

        $this->cachedDiskConfigSig = $sig;
        return $this->cachedDisk = 'r2_local_fallback';
    }

    /**
     * Build clickable Google Maps link from coordinates.
     */
    public function buildGoogleMapsUrl(?float $latitude, ?float $longitude): ?string
    {
        if ($latitude === null || $longitude === null) {
            return null;
        }

        $latStr = number_format($latitude, 6, '.', '');
        $lngStr = number_format($longitude, 6, '.', '');

        return "https://maps.google.com/?q={$latStr},{$lngStr}";
    }

    /**
     * Unified pipeline: orient, resize, reverse-geocode actual device coordinates,
     * render GPS Map Camera bottom overlay card + map tile pin (without printing any URL onto the image),
     * compress under 300 KB, and upload to R2.
     *
     * @return array{
     *     path: string,
     *     url: string,
     *     size_kb: int,
     *     disk: string,
     *     stamp_text: string,
     *     latitude: float|null,
     *     longitude: float|null,
     *     location_map_url: string|null,
     *     stamped_at: string,
     *     address_summary: string,
     *     full_address: string
     * }
     */
    public function stampAndUpload(
        UploadedFile $file,
        string $directory,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $capturedAt = null,
        ?string $exactPath = null,
        Lead|Project|array|null $consumerContext = null,
        ?string $capturedAtFormatted = null,
        ?string $cleanFilename = null,
        bool $applyGeotagOverlay = true
    ): array {
        $this->ensureSufficientImageMemory();
        $manager = ImageManager::gd();
        try {
            $image = $manager->read($file->getRealPath());
        } catch (\Throwable $e) {
            try {
                $image = $manager->read($file->getContent());
            } catch (\Throwable) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'photo' => 'Uploaded file is not a valid readable image.',
                ]);
            }
        }

        $this->ensureSufficientImageMemory();
        return $this->processAndUploadImage($image, $directory, $latitude, $longitude, $exactPath, $capturedAt, $consumerContext, $capturedAtFormatted, $cleanFilename, $applyGeotagOverlay);
    }

    /**
     * Burn the clean GPS Location & Timestamp Tag Bar onto the bottom of the 60-second
     * wiring connection video via ffmpeg (drawbox + drawtext) when available, falling back
     * gracefully to uploading the original video with stored metadata if ffmpeg is unavailable.
     *
     * @return array{
     *     path: string,
     *     url: string,
     *     size_kb: int,
     *     mime_type: string,
     *     disk: string,
     *     filename: string,
     *     watermark_applied: bool,
     *     watermark_text: string,
     *     location_map_url: string|null,
     *     captured_at_formatted: string
     * }
     */
    public function watermarkAndUploadWiringVideo(
        UploadedFile $file,
        string $directory,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $capturedAt = null,
        ?string $capturedAtFormatted = null,
        ?string $exactPath = null,
        ?string $cleanFilename = null
    ): array {
        $stampedAt = $this->resolveStampedAt($capturedAt, $capturedAtFormatted);
        $geo = $this->reverseGeocode($latitude, $longitude);

        $city = trim((string) ($geo['city'] ?? ''));
        $state = trim((string) ($geo['state'] ?? ''));
        $pincode = trim((string) ($geo['pincode'] ?? ''));
        $locationParts = array_values(array_filter([$city, $state, $pincode]));
        $locationLabel = $locationParts !== []
            ? implode(', ', $locationParts)
            : (string) ($geo['heading'] ?? 'Site Location, India');

        $latStr = $latitude !== null ? number_format($latitude, 6, '.', '') : 'N/A';
        $lngStr = $longitude !== null ? number_format($longitude, 6, '.', '') : 'N/A';
        $formattedOverride = preg_replace('/\s+/', ' ', trim((string) ($capturedAtFormatted ?? '')));
        $timeLabel = $formattedOverride !== ''
            ? $formattedOverride
            : ($stampedAt->format('d/m/Y h:i A') . ' IST');

        $watermarkText = "{$locationLabel} | Lat {$latStr}° Long {$lngStr}° | {$timeLabel} | Captured by Ztrack GPS Camera";
        $mapUrl = $this->buildGoogleMapsUrl($latitude, $longitude);

        $realPath = $file->getRealPath();
        $watermarkedTempPath = null;
        $watermarkApplied = false;

        if ($realPath && is_file($realPath) && !app()->runningUnitTests()) {
            $watermarkedTempPath = $this->tryBurnVideoWatermarkWithFfmpeg($realPath, $watermarkText);
            if ($watermarkedTempPath !== null && is_file($watermarkedTempPath) && filesize($watermarkedTempPath) > 0) {
                $watermarkApplied = true;
            } else {
                $watermarkedTempPath = null;
            }
        }

        if ($watermarkApplied && $watermarkedTempPath !== null) {
            try {
                $safeCleanName = $this->sanitizeDispositionFilename($cleanFilename);
                $filename = $exactPath
                    ? ltrim($exactPath, '/')
                    : ($safeCleanName !== null
                        ? trim($directory, '/') . '/' . Str::random(10) . '/' . $safeCleanName
                        : trim($directory, '/') . '/' . Str::uuid()->toString() . '.mp4');
                $dispositionName = $safeCleanName ?? basename($filename);
                $disk = $this->disk();
                $sizeBytes = (int) filesize($watermarkedTempPath);
                $stream = @fopen($watermarkedTempPath, 'rb');
                if (is_resource($stream)) {
                    try {
                        Storage::disk($disk)->put($filename, $stream, $this->putOptions($dispositionName, 'video/mp4'));
                    } finally {
                        fclose($stream);
                    }
                } else {
                    Storage::disk($disk)->put($filename, file_get_contents($watermarkedTempPath), $this->putOptions($dispositionName, 'video/mp4'));
                }

                return [
                    'path' => $filename,
                    'url' => $this->url($filename, $disk),
                    'size_kb' => (int) max(1, ceil(max(1, $sizeBytes) / 1024)),
                    'mime_type' => 'video/mp4',
                    'disk' => $disk,
                    'filename' => $dispositionName,
                    'watermark_applied' => true,
                    'watermark_text' => $watermarkText,
                    'location_map_url' => $mapUrl,
                    'captured_at_formatted' => $timeLabel,
                ];
            } finally {
                @unlink($watermarkedTempPath);
            }
        }

        $stored = $this->uploadRawFile($file, $directory, $exactPath, $cleanFilename);

        return $stored + [
            'watermark_applied' => false,
            'watermark_text' => $watermarkText,
            'location_map_url' => $mapUrl,
            'captured_at_formatted' => $timeLabel,
        ];
    }

    private function tryBurnVideoWatermarkWithFfmpeg(string $inputPath, string $watermarkText): ?string
    {
        $ffmpegBin = $this->resolveFfmpegBinary();
        if ($ffmpegBin === null) {
            return null;
        }

        $outputPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ztrack_wm_' . Str::random(12) . '.mp4';
        $asciiText = str_replace('°', ' deg', $watermarkText);
        $escapedText = str_replace(['\\', ':', "'", '%'], ['\\\\', '\\:', "\\'", '\\%'], $asciiText);

        $fontPath = $this->resolveFontPath(false);
        $fontFilter = '';
        if ($fontPath !== null) {
            $escapedFont = str_replace(['\\', ':', "'"], ['/', '\\:', "\\'"], $fontPath);
            $fontFilter = "fontfile='{$escapedFont}':";
        }

        $vf = "drawbox=y=ih-46:color=black@0.68:width=iw:height=46:t=fill,"
            . "drawtext={$fontFilter}text='{$escapedText}':fontcolor=white:fontsize=16:x=(w-text_w)/2:y=h-31";

        try {
            $process = new \Symfony\Component\Process\Process([
                $ffmpegBin,
                '-y',
                '-i',
                $inputPath,
                '-vf',
                $vf,
                '-c:v',
                'libx264',
                '-preset',
                'veryfast',
                '-crf',
                '26',
                '-c:a',
                'copy',
                '-movflags',
                '+faststart',
                $outputPath,
            ]);
            $process->setTimeout(60);
            $process->run();

            if ($process->isSuccessful() && is_file($outputPath) && filesize($outputPath) > 0) {
                return $outputPath;
            }

            Log::info('ffmpeg wiring video watermark skipped/failed; falling back to metadata banner.', [
                'exit_code' => $process->getExitCode(),
                'error' => mb_substr($process->getErrorOutput(), 0, 300),
            ]);
        } catch (\Throwable $e) {
            Log::info('ffmpeg execution error; falling back to original wiring video.', [
                'error' => $e->getMessage(),
            ]);
        }

        @unlink($outputPath);

        return null;
    }

    private function resolveFfmpegBinary(): ?string
    {
        $configured = trim((string) config('services.ffmpeg.binary', 'ffmpeg'));
        $candidates = array_values(array_unique(array_filter([
            $configured !== '' ? $configured : null,
            'ffmpeg',
            'C:\\ffmpeg\\bin\\ffmpeg.exe',
            '/usr/bin/ffmpeg',
            '/usr/local/bin/ffmpeg',
        ])));

        foreach ($candidates as $bin) {
            try {
                $probe = new \Symfony\Component\Process\Process([$bin, '-version']);
                $probe->setTimeout(3);
                $probe->run();
                if ($probe->isSuccessful()) {
                    return $bin;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * Upload a clean PII/cheque document (EXIF stripped, WebP compressed, ZERO GPS overlay card).
     */
    public function uploadCleanDocument(
        UploadedFile $file,
        string $directory,
        ?string $exactPath = null,
        ?string $cleanFilename = null
    ): array {
        return $this->stampAndUpload(
            $file,
            $directory,
            null,
            null,
            null,
            $exactPath,
            null,
            null,
            $cleanFilename,
            false
        );
    }

    /**
     * Backward-compatible alias routing through the unified stampAndUpload() pipeline.
     */
    public function uploadGeoTaggedPhoto(
        UploadedFile $file,
        string $directory,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $stampLabel = null,
        ?string $exactPath = null,
        ?string $capturedAt = null,
        Lead|Project|array|null $consumerContext = null,
        ?string $capturedAtFormatted = null,
        ?string $cleanFilename = null,
        bool $applyGeotagOverlay = true
    ): array {
        return $this->stampAndUpload($file, $directory, $latitude, $longitude, $capturedAt, $exactPath, $consumerContext, $capturedAtFormatted, $cleanFilename, $applyGeotagOverlay);
    }

    /**
     * Backward-compatible alias for stampAndUpload.
     */
    public function storeCompressedImage(
        UploadedFile $file,
        string $directory,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $stampLabel = null,
        ?string $exactPath = null,
        ?string $capturedAt = null,
        Lead|Project|array|null $consumerContext = null,
        ?string $capturedAtFormatted = null,
        ?string $cleanFilename = null,
        bool $applyGeotagOverlay = true
    ): array {
        return $this->stampAndUpload($file, $directory, $latitude, $longitude, $capturedAt, $exactPath, $consumerContext, $capturedAtFormatted, $cleanFilename, $applyGeotagOverlay);
    }

    /**
     * Decode a base64 signature/image, apply GPS Map Camera overlay card, and upload to R2.
     */
    public function uploadStampedBase64Image(
        string $base64Data,
        string $directory,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $exactPath = null,
        ?string $capturedAt = null,
        Lead|Project|array|null $consumerContext = null,
        ?string $capturedAtFormatted = null,
        ?string $cleanFilename = null
    ): array {
        $raw = $base64Data;
        if (str_contains($raw, ',')) {
            [, $raw] = explode(',', $raw, 2);
        }

        $binary = base64_decode($raw, true);
        if ($binary === false || $binary === '') {
            throw new \InvalidArgumentException('Invalid base64 image data.');
        }

        $this->ensureSufficientImageMemory();
        $manager = ImageManager::gd();
        $image = $manager->read($binary);

        return $this->processAndUploadImage($image, $directory, $latitude, $longitude, $exactPath, $capturedAt, $consumerContext, $capturedAtFormatted, $cleanFilename);
    }

    /**
     * Upload a raw PDF (or non-image document) directly to Cloudflare R2.
     *
     * @return array{path: string, url: string, size_kb: int, mime_type: string, disk: string, filename: string}
     */
    public function uploadRawFile(UploadedFile $file, string $directory, ?string $exactPath = null, ?string $cleanFilename = null): array
    {
        // Storage extension comes from the byte-sniffed MIME type, never the client-supplied name
        $ext = UploadSecurityMiddleware::canonicalExtension($file, 'pdf');
        $safeCleanName = $this->sanitizeDispositionFilename($cleanFilename);
        if ($exactPath) {
            $filename = ltrim($exactPath, '/');
        } elseif ($safeCleanName !== null) {
            $filename = trim($directory, '/') . '/' . Str::random(10) . '/' . $safeCleanName;
        } else {
            $filename = trim($directory, '/') . '/' . Str::uuid()->toString() . '.' . $ext;
        }

        $dispositionName = $safeCleanName ?? basename($filename);
        $options = $this->putOptions($dispositionName);
        $disk = $this->disk();
        $realPath = $file->getRealPath();
        $sizeBytes = ($realPath && is_file($realPath)) ? (int) filesize($realPath) : (int) ($file->getSize() ?: 0);

        $stream = $realPath ? @fopen($realPath, 'rb') : false;
        if (is_resource($stream)) {
            try {
                Storage::disk($disk)->put($filename, $stream, $options);
            } finally {
                fclose($stream);
            }
        } else {
            $contents = file_get_contents($realPath);
            $sizeBytes = $sizeBytes > 0 ? $sizeBytes : strlen((string) $contents);
            Storage::disk($disk)->put($filename, $contents, $options);
        }

        return [
            'path' => $filename,
            'url' => $this->url($filename, $disk),
            'size_kb' => (int) max(1, ceil(max(1, $sizeBytes) / 1024)),
            'mime_type' => $file->getMimeType() ?: 'application/pdf',
            'disk' => $disk,
            'filename' => $dispositionName,
        ];
    }

    /**
     * Backward-compatible alias for uploadRawFile.
     */
    public function storeRawFile(UploadedFile $file, string $directory, ?string $exactPath = null, ?string $cleanFilename = null): array
    {
        return $this->uploadRawFile($file, $directory, $exactPath, $cleanFilename);
    }

    /**
     * Upload generated PDF or binary payload directly to Cloudflare R2.
     *
     * @return array{path: string, url: string, size_kb: int, disk: string, filename: string}
     */
    public function storeBinary(string $binary, string $path, ?string $cleanFilename = null): array
    {
        $disk = $this->disk();
        $normalizedPath = ltrim($path, '/');
        $dispositionName = $this->sanitizeDispositionFilename($cleanFilename) ?? basename($normalizedPath);
        Storage::disk($disk)->put($normalizedPath, $binary, $this->putOptions($dispositionName));

        return [
            'path' => $normalizedPath,
            'url' => $this->url($normalizedPath, $disk),
            'size_kb' => (int) max(1, ceil(strlen($binary) / 1024)),
            'disk' => $disk,
            'filename' => $dispositionName,
        ];
    }

    /**
     * Upload either an image (via unified stampAndUpload pipeline) or a PDF file to R2.
     */
    public function uploadPhotoOrPdf(
        UploadedFile $file,
        string $directory,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $capturedAt = null,
        Lead|Project|array|null $consumerContext = null,
        ?string $capturedAtFormatted = null,
        ?string $cleanFilename = null,
        bool $applyGeotagOverlay = true
    ): array {
        $mime = strtolower((string) $file->getMimeType());
        if (str_starts_with($mime, 'image/')) {
            return $this->stampAndUpload($file, $directory, $latitude, $longitude, $capturedAt, null, $consumerContext, $capturedAtFormatted, $cleanFilename, $applyGeotagOverlay);
        }

        return $this->uploadRawFile($file, $directory, null, $cleanFilename);
    }

    /**
     * Generate a short-lived (default 20-minute) presigned URL for a private R2 object key,
     * falling back cleanly to local /storage/... or /media-fallback/... URLs during offline Windows dev.
     */
    public function getSignedUrl(?string $path, int $minutes = self::SIGNED_URL_TTL_MINUTES): ?string
    {
        if (empty($path)) {
            return null;
        }

        $trimmed = trim($path);
        if ($trimmed === '') {
            return null;
        }

        // Preserve already-signed AWS/R2 V4 presigned URLs without double-signing
        if (str_contains($trimmed, 'X-Amz-Signature=') || str_contains($trimmed, 'X-Amz-Credential=')) {
            return $trimmed;
        }

        $targetDisk = $this->disk();
        $isFullUrl = str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://');
        $cleanPath = $this->extractPathFromUrl($trimmed);

        if ($cleanPath === null || $cleanPath === '') {
            return null;
        }

        if ($targetDisk === 'r2') {
            $shouldSign = !$isFullUrl || $this->isR2ManagedUrl($trimmed);
            if ($shouldSign) {
                try {
                    return Storage::disk('r2')->temporaryUrl($cleanPath, now()->addMinutes($minutes));
                } catch (\Throwable $e) {
                    // Storage::fake('r2') in unit tests uses LocalFilesystemAdapter without temporaryUrl()
                    return $this->url($cleanPath, 'r2');
                }
            }

            return $this->resolveReachableUrl($trimmed);
        }

        // Offline Windows dev / test fallback: serve local storage/fallback URLs cleanly
        if ($isFullUrl) {
            $parsedPath = ltrim((string) parse_url($trimmed, PHP_URL_PATH), '/');
            $isLocalRoute = str_starts_with($parsedPath, 'media-fallback/') || str_starts_with($parsedPath, 'storage/');
            if (!$isLocalRoute) {
                if (!$this->isR2ManagedUrl($trimmed)) {
                    return $this->resolveReachableUrl($trimmed);
                }
                // For legacy R2 URLs offline, only rewrite to local disk if the file actually exists locally
                try {
                    if (Storage::disk('public')->exists($cleanPath)) {
                        return $this->url($cleanPath, 'public');
                    }
                    if (Storage::disk('r2_local_fallback')->exists($cleanPath)) {
                        return $this->url($cleanPath, 'r2_local_fallback');
                    }
                } catch (\Throwable) {
                }

                return $this->resolveReachableUrl($trimmed);
            }
        }

        try {
            if (Storage::disk('public')->exists($cleanPath) && !Storage::disk('r2_local_fallback')->exists($cleanPath)) {
                return $this->url($cleanPath, 'public');
            }
        } catch (\Throwable) {
            // Fall through to active fallback disk URL
        }

        return $this->url($cleanPath, $targetDisk);
    }

    /**
     * Replace stored R2 object keys in a serialized model array with 20-minute presigned URLs.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $columns
     * @return array<string, mixed>
     */
    public function signPayloadColumns(array $payload, array $columns, int $minutes = self::SIGNED_URL_TTL_MINUTES): array
    {
        foreach ($columns as $column) {
            if (!empty($payload[$column]) && is_string($payload[$column])) {
                $payload[$column] = $this->getSignedUrl($payload[$column], $minutes);
            }
        }

        if (isset($payload['artifact_locations_json']) && is_array($payload['artifact_locations_json'])) {
            foreach ($payload['artifact_locations_json'] as $slot => $meta) {
                if (is_array($meta) && !empty($meta['url']) && is_string($meta['url'])) {
                    $payload['artifact_locations_json'][$slot]['url'] = $this->getSignedUrl($meta['url'], $minutes);
                }
            }
        }

        return $payload;
    }

    private function isR2ManagedUrl(string $url): bool
    {
        $publicBase = rtrim((string) config('filesystems.disks.r2.url', ''), '/');
        if ($publicBase !== '' && str_starts_with($url, $publicBase . '/')) {
            return true;
        }

        $endpointBase = rtrim((string) config('filesystems.disks.r2.endpoint', ''), '/');
        if ($endpointBase !== '' && str_starts_with($url, $endpointBase . '/')) {
            return true;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return str_ends_with($host, '.r2.dev') || str_ends_with($host, '.r2.cloudflarestorage.com');
    }

    public function url(?string $path, ?string $disk = null): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $this->resolveReachableUrl($path);
        }

        $targetDisk = $disk ?? $this->disk();
        $cleanPath = ltrim($path, '/');

        if (in_array($targetDisk, ['r2_local_fallback', 'public'], true)) {
            $requestOrigin = $this->activeRequestOrigin();
            if ($requestOrigin !== null) {
                $prefix = $targetDisk === 'public' ? '/storage' : '/media-fallback';
                return $requestOrigin . $prefix . '/' . $cleanPath;
            }
        }

        if ($targetDisk === 'r2') {
            try {
                return Storage::disk('r2')->temporaryUrl($cleanPath, now()->addMinutes(self::SIGNED_URL_TTL_MINUTES));
            } catch (\Throwable) {
                // LocalFilesystemAdapter (Storage::fake('r2')) falls back to disk url() below
            }
        }

        $resolved = Storage::disk($targetDisk)->url($cleanPath);

        if (str_starts_with($resolved, '/')) {
            return rtrim((string) config('app.url', 'http://localhost'), '/') . $resolved;
        }

        return $this->resolveReachableUrl($resolved);
    }

    /**
     * Rewrite stale loopback fallback URLs (127.0.0.1 / localhost / 10.0.2.2) to the active
     * reachable origin while leaving Cloudflare R2 HTTPS URLs completely untouched.
     */
    public function resolveReachableUrl(?string $url): ?string
    {
        if (empty($url)) {
            return null;
        }

        if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://') && !str_starts_with($url, '/')) {
            return $this->getSignedUrl($url);
        }

        if (str_starts_with($url, 'https://')) {
            return $url;
        }

        if (!str_starts_with($url, 'http://')) {
            return $url;
        }

        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        $isLocalLoopback = in_array($host, ['127.0.0.1', 'localhost', '10.0.2.2', '0.0.0.0'], true);
        $isFallbackRoute = str_starts_with($path, '/media-fallback/') || str_starts_with($path, '/storage/');

        if (!$isLocalLoopback || !$isFallbackRoute) {
            return $url;
        }

        $targetOrigin = $this->activeRequestOrigin();
        if ($targetOrigin === null) {
            $configured = rtrim((string) config('app.url', ''), '/');
            if ($configured !== '' && !str_contains($configured, '127.0.0.1') && !str_contains($configured, 'localhost')) {
                $targetOrigin = $configured;
            }
        }

        if ($targetOrigin === null) {
            return $url;
        }

        $query = isset($parts['query']) && $parts['query'] !== '' ? ('?' . $parts['query']) : '';
        return $targetOrigin . $path . $query;
    }

    private function activeRequestOrigin(): ?string
    {
        if (app()->runningUnitTests() || app()->runningInConsole() || !app()->bound('request')) {
            return null;
        }

        try {
            $request = request();
            if ($request === null) {
                return null;
            }
            $origin = rtrim((string) $request->getSchemeAndHttpHost(), '/');
            if ($origin === '' || str_contains($origin, '127.0.0.1') || str_contains($origin, 'localhost')) {
                return null;
            }
            return $origin;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Resolve relative R2 storage key from a stored HTTPS URL or relative path.
     */
    public function extractPathFromUrl(?string $urlOrPath): ?string
    {
        if (empty($urlOrPath)) {
            return null;
        }

        if (!str_starts_with($urlOrPath, 'http://') && !str_starts_with($urlOrPath, 'https://')) {
            return ltrim($urlOrPath, '/');
        }

        $publicBase = rtrim((string) config('filesystems.disks.r2.url', ''), '/');
        if ($publicBase !== '' && str_starts_with($urlOrPath, $publicBase . '/')) {
            return ltrim(substr($urlOrPath, strlen($publicBase) + 1), '/');
        }

        $parsedPath = (string) parse_url($urlOrPath, PHP_URL_PATH);
        $parsedPath = ltrim($parsedPath, '/');

        foreach (['storage/', 'media-fallback/'] as $prefix) {
            if (str_starts_with($parsedPath, $prefix)) {
                return substr($parsedPath, strlen($prefix));
            }
        }

        $bucket = trim((string) config('filesystems.disks.r2.bucket'), '/');
        if ($bucket !== '' && str_starts_with($parsedPath, $bucket . '/')) {
            return substr($parsedPath, strlen($bucket) + 1);
        }

        return $parsedPath;
    }

    public function signedDownloadUrl(string $type, int|string $id, int $minutes = 60): string
    {
        return URL::temporarySignedRoute('media.download', now()->addMinutes($minutes), [
            'type' => $type,
            'id' => $id,
        ]);
    }

    public function delete(?string $pathOrUrl, ?string $disk = null): void
    {
        $path = $this->extractPathFromUrl($pathOrUrl);
        if (empty($path)) {
            return;
        }

        $targetDisk = $disk ?? $this->disk();
        if (Storage::disk($targetDisk)->exists($path)) {
            Storage::disk($targetDisk)->delete($path);
        }
    }

    /**
     * Format legacy single-line summary stamp text (preserved for API diagnostics and test contracts).
     */
    public function formatGeoStampText(?float $latitude, ?float $longitude, ?Carbon $stampedAt = null): string
    {
        $timestamp = ($stampedAt ?? now('Asia/Kolkata'))->copy()->timezone('Asia/Kolkata')->format('d-M-Y h:i:s A') . ' IST';
        $latStr = $latitude !== null ? number_format($latitude, 6, '.', '') : 'N/A';
        $lngStr = $longitude !== null ? number_format($longitude, 6, '.', '') : 'N/A';

        return sprintf('Lat: %s | Lng: %s | %s', $latStr, $lngStr, $timestamp);
    }

    /**
     * Reverse-geocode rounded 4-decimal coordinates via Nominatim/OSM with 24h Redis/Cache persistence.
     *
     * @return array{heading: string, full_address: string}
     */
    public function reverseGeocode(?float $latitude, ?float $longitude): array
    {
        if ($latitude === null || $longitude === null) {
            return [
                'heading' => 'Ztrack Solar Site, India',
                'full_address' => 'GPS coordinates unavailable',
            ];
        }

        if (abs($latitude) < 0.0001 && abs($longitude) < 0.0001) {
            return [
                'heading' => 'Site Location, India',
                'full_address' => 'Lat 0.000000, Lng 0.000000',
            ];
        }

        $latStr = number_format($latitude, 6, '.', '');
        $lngStr = number_format($longitude, 6, '.', '');
        $latKey = number_format($latitude, 4, '.', '');
        $lngKey = number_format($longitude, 4, '.', '');
        $cacheKey = "ztrack:geo:rev:{$latKey}:{$lngKey}";

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && !empty($cached['heading']) && !empty($cached['full_address'])) {
            return $cached;
        }

        if ($this->shouldPerformExternalGeoLookup()) {
            // Exponential backoff (500ms, 1000ms) + circuit breaker: when Nominatim is down the
            // breaker opens and uploads fall back to coordinates instantly instead of stalling.
            $parsed = CircuitBreaker::call('nominatim', function () use ($latKey, $lngKey, $latStr, $lngStr) {
                $response = $this->geoHttpClient('application/json')
                    ->get('https://nominatim.openstreetmap.org/reverse', [
                        'format' => 'jsonv2',
                        'lat' => $latKey,
                        'lon' => $lngKey,
                        'zoom' => 18,
                        'addressdetails' => 1,
                    ]);

                if ($response->serverError()) {
                    throw new \RuntimeException('Nominatim HTTP ' . $response->status());
                }

                $json = $response->successful() ? $response->json() : null;

                return is_array($json) ? $this->parseNominatimPayload($json, $latStr, $lngStr) : null;
            }, function (\Throwable $e) {
                Log::info('Nominatim reverse-geocode fallback triggered.', ['error' => $e->getMessage()]);

                return null;
            });

            if (is_array($parsed)) {
                Cache::put($cacheKey, $parsed, now()->addHours(self::GEO_CACHE_TTL_HOURS));
                return $parsed;
            }
        }

        return [
            'heading' => 'Site Location, India',
            'full_address' => "Lat {$latStr}, Lng {$lngStr}",
            'city' => null,
            'state' => null,
            'pincode' => null,
        ];
    }

    private function parseNominatimPayload(array $json, string $latStr, string $lngStr): array
    {
        $addr = is_array($json['address'] ?? null) ? $json['address'] : [];

        $city = trim((string) (
            $addr['city']
            ?? $addr['town']
            ?? $addr['village']
            ?? $addr['municipality']
            ?? $addr['city_district']
            ?? $addr['county']
            ?? $addr['state_district']
            ?? ''
        ));
        $state = trim((string) ($addr['state'] ?? $addr['region'] ?? ''));
        $country = trim((string) ($addr['country'] ?? 'India')) ?: 'India';

        $headingParts = array_values(array_unique(array_filter([$city, $state, $country])));
        $heading = $headingParts !== [] ? implode(', ', $headingParts) : 'Site Location, India';

        $street = trim(implode(' ', array_filter([
            $addr['house_number'] ?? null,
            $addr['road'] ?? null,
        ])));
        $area = $addr['neighbourhood'] ?? $addr['suburb'] ?? $addr['residential'] ?? $addr['quarter'] ?? null;
        $postcode = $addr['postcode'] ?? null;

        $fullParts = array_values(array_unique(array_filter([
            $street !== '' ? $street : null,
            $area,
            $city !== '' ? $city : null,
            $state !== '' ? $state : null,
            $postcode,
            $country,
        ])));

        $displayName = trim((string) ($json['display_name'] ?? ''));
        $fullAddress = count($fullParts) >= 3
            ? implode(', ', $fullParts)
            : ($displayName !== '' ? $displayName : "Lat {$latStr}, Lng {$lngStr}");

        return [
            'heading' => $heading,
            'full_address' => $fullAddress,
            'city' => $city !== '' ? $city : null,
            'state' => $state !== '' ? $state : null,
            'pincode' => $postcode ? trim((string) $postcode) : null,
        ];
    }

    /**
     * Resolve overlay heading + address strictly from actual device GPS coordinates
     * via cached reverse-geocoding (ignoring any saved consumer Lead/Project address).
     *
     * @return array{heading: string, full_address: string}
     */
    private function resolveGeoOverlayData(
        ?float $latitude,
        ?float $longitude,
        Lead|Project|array|null $consumerContext = null
    ): array {
        return $this->reverseGeocode($latitude, $longitude);
    }

    private function sanitizeDispositionFilename(?string $cleanFilename): ?string
    {
        if ($cleanFilename === null) {
            return null;
        }

        $base = basename(trim($cleanFilename));
        $base = str_replace(['"', "\r", "\n", '\\', '/'], '', $base);

        return $base !== '' ? $base : null;
    }

    /**
     * @return array<string, string>
     */
    private function putOptions(?string $cleanFilename = null, ?string $contentType = null): array
    {
        $options = [
            'CacheControl' => 'private, max-age=1200',
        ];

        $safe = $this->sanitizeDispositionFilename($cleanFilename);
        if ($safe !== null) {
            $options['ContentDisposition'] = 'inline; filename="' . $safe . '"';
        }

        if ($contentType !== null && $contentType !== '') {
            $options['ContentType'] = $contentType;
        }

        return $options;
    }

    private function processAndUploadImage(
        $image,
        string $directory,
        ?float $latitude,
        ?float $longitude,
        ?string $exactPath = null,
        ?string $capturedAt = null,
        Lead|Project|array|null $consumerContext = null,
        ?string $capturedAtFormatted = null,
        ?string $cleanFilename = null,
        bool $applyGeotagOverlay = true
    ): array {
        $this->ensureSufficientImageMemory();
        try {
            $image->orient();
        } catch (\Throwable) {
            // Ignore missing EXIF extension or malformed camera orientation tags
        }
        $image->scaleDown(width: 1440, height: 1440);

        $stampedAt = null;
        $geo = ['heading' => null, 'full_address' => null];
        $mapUrl = null;
        $stampText = null;

        if ($applyGeotagOverlay) {
            $stampedAt = $this->resolveStampedAt($capturedAt, $capturedAtFormatted);
            $geo = $this->resolveGeoOverlayData($latitude, $longitude, $consumerContext);
            if ($capturedAtFormatted !== null && trim($capturedAtFormatted) !== '') {
                $geo['captured_at_formatted'] = trim($capturedAtFormatted);
            }
            $mapUrl = $this->buildGoogleMapsUrl($latitude, $longitude);
            $stampText = $this->formatGeoStampText($latitude, $longitude, $stampedAt);

            try {
                $this->applyGpsMapCameraOverlay($image, $latitude, $longitude, $stampedAt, $geo);
            } catch (\Throwable $e) {
                Log::warning('GPS Map Camera overlay failed; uploading compressed photo without overlay.', [
                    'error' => $e->getMessage(),
                ]);
            }
        } else {
            // Clean document mode (PII / Cheques): strip coordinates and render zero overlay card
            $latitude = null;
            $longitude = null;
        }

        // Strip all raw camera EXIF/IPTC/XMP metadata so device serials & GPS tags are never leaked
        try {
            $image->removeProfile();
        } catch (\Throwable) {
            // GD backend already drops profiles on WebP encode
        }

        // GD WebP encoding writes pure pixel data without EXIF/IPTC/XMP metadata
        $binary = $this->encodeUnderLimit($image);
        $safeCleanName = $this->sanitizeDispositionFilename($cleanFilename);
        if ($safeCleanName !== null && !str_contains($safeCleanName, '.')) {
            $safeCleanName .= '.webp';
        }
        if ($exactPath) {
            $filename = ltrim($exactPath, '/');
        } elseif ($safeCleanName !== null) {
            $filename = trim($directory, '/') . '/' . Str::random(10) . '/' . $safeCleanName;
        } else {
            $filename = trim($directory, '/') . '/' . Str::uuid()->toString() . '.webp';
        }
        $dispositionName = $safeCleanName ?? basename($filename);
        $disk = $this->disk();

        Storage::disk($disk)->put($filename, $binary, $this->putOptions($dispositionName, 'image/webp'));

        return [
            'path' => $filename,
            'url' => $this->url($filename, $disk),
            'size_kb' => (int) max(1, ceil(strlen($binary) / 1024)),
            'disk' => $disk,
            'filename' => $dispositionName,
            'geotagged' => $applyGeotagOverlay,
            'stamp_text' => $stampText,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'location_map_url' => $mapUrl,
            'stamped_at' => $stampedAt?->toIso8601String(),
            'address_summary' => $geo['heading'],
            'full_address' => $geo['full_address'],
        ];
    }

    private function resolveStampedAt(?string $capturedAt, ?string $capturedAtFormatted = null): Carbon
    {
        if (!empty($capturedAt)) {
            try {
                return Carbon::parse($capturedAt, 'Asia/Kolkata');
            } catch (\Throwable) {
                // Fall back below if client sent unparseable string
            }
        }

        if (!empty($capturedAtFormatted)) {
            try {
                $parsed = Carbon::createFromFormat('l, d/m/Y h:i A \G\M\T P', trim($capturedAtFormatted));
                if ($parsed instanceof Carbon) {
                    return $parsed;
                }
            } catch (\Throwable) {
                // Fall back to server IST timestamp if unparseable
            }
        }

        return now('Asia/Kolkata');
    }

    /**
     * Draw the GPS Map Camera bottom overlay card:
     * Left (~22% width): rounded mini static map tile (or crisp vector map fallback) with red pin.
     * Right: semi-transparent dark rounded card rgba(15, 23, 42, 0.80) with 5-line white sans-serif info.
     * Intentionally omits all location URLs from the rendered image so links never leak on download.
     */
    private function applyGpsMapCameraOverlay(
        $image,
        ?float $latitude,
        ?float $longitude,
        Carbon $stampedAt,
        array $geo
    ): void {
        $width = max(1, $image->width());
        $height = max(1, $image->height());

        $latStr = $latitude !== null ? number_format($latitude, 6, '.', '') : 'N/A';
        $lngStr = $longitude !== null ? number_format($longitude, 6, '.', '') : 'N/A';

        $line1 = (string) ($geo['heading'] ?? 'Site Location, India');
        $line2Raw = (string) ($geo['full_address'] ?? "Lat {$latStr}, Lng {$lngStr}");
        $line3 = "Lat {$latStr}° Long {$lngStr}°";
        $formattedOverride = preg_replace('/\s+/', ' ', trim((string) ($geo['captured_at_formatted'] ?? '')));
        $line4 = $formattedOverride !== ''
            ? $formattedOverride
            : ($stampedAt->format('l, d/m/Y h:i A') . ' GMT ' . $stampedAt->format('P'));
        $line5 = 'Note : Captured by Ztrack GPS Camera';

        $isCompact = $width < 480 || $height < 260;
        $margin = max(4, (int) round($width * 0.02));
        $gap = max(4, (int) round($width * 0.012));
        $totalW = max(80, $width - (2 * $margin));
        $mapW = max(36, (int) round($totalW * 0.22));
        $cardW = max(60, $totalW - $mapW - $gap);

        $scale = $isCompact
            ? max(0.32, min($width / 960.0, $height / 360.0))
            : max(0.55, min(1.25, $width / 1050.0));

        $headingSize = max(7.0, round(21.0 * $scale, 1));
        $bodySize = max(5.5, round(13.5 * $scale, 1));
        $smallSize = max(5.0, round(12.0 * $scale, 1));

        $padX = max(5, (int) round(14 * $scale));
        $padY = max(4, (int) round(10 * $scale));
        $lineGap = max(2, (int) round(4.5 * $scale));
        $radius = max(4, (int) round(12 * $scale));

        $boldFont = $this->resolveFontPath(true);
        $regularFont = $this->resolveFontPath(false);

        $maxTextW = max(40, $cardW - (2 * $padX));
        $maxAddrLines = $isCompact ? 1 : 2;

        $line1Fit = $this->truncateToWidth($line1, $boldFont, $headingSize, $maxTextW);
        $addrLines = $this->wrapTextToWidth($line2Raw, $regularFont, $bodySize, $maxTextW, $maxAddrLines);
        $line3Fit = $this->truncateToWidth($line3, $regularFont, $bodySize, $maxTextW);
        $line4Fit = $this->truncateToWidth($line4, $regularFont, $bodySize, $maxTextW);
        $line5Fit = $this->truncateToWidth($line5, $regularFont, $smallSize, $maxTextW);

        $rows = [
            ['text' => $line1Fit, 'font' => $boldFont, 'size' => $headingSize, 'color' => [255, 255, 255]],
        ];
        foreach ($addrLines as $addrLine) {
            $rows[] = ['text' => $addrLine, 'font' => $regularFont, 'size' => $bodySize, 'color' => [226, 232, 240]];
        }
        $rows[] = ['text' => $line3Fit, 'font' => $regularFont, 'size' => $bodySize, 'color' => [255, 255, 255]];
        $rows[] = ['text' => $line4Fit, 'font' => $regularFont, 'size' => $bodySize, 'color' => [241, 245, 249]];
        $rows[] = ['text' => $line5Fit, 'font' => $regularFont, 'size' => $smallSize, 'color' => [226, 232, 240]];

        $rowHeights = [];
        $contentHeight = 0;
        foreach ($rows as $idx => $row) {
            $h = $this->measureLineHeight($row['font'], $row['size']);
            $rowHeights[$idx] = $h;
            $contentHeight += $h;
            if ($idx > 0) {
                $contentHeight += $lineGap;
            }
        }

        $maxAllowedCardH = max(36, (int) round($height * ($isCompact ? 0.48 : 0.42)));
        $cardH = min($maxAllowedCardH, $contentHeight + (2 * $padY));
        $cardY = max(0, $height - $cardH - $margin);
        $mapX = $margin;
        $cardX = $margin + $mapW + $gap;

        $manager = ImageManager::gd();

        // 1. Left Box (~22% width): Static Map Tile + Red Location Pin (or crisp vector fallback)
        $mapBox = $this->buildMapPinBox($manager, $mapW, $cardH, $radius, $latitude, $longitude);
        $image->place($mapBox, 'top-left', $mapX, $cardY);

        // 2. Right Card: Uniform rgba(15, 23, 42, 0.80) rounded card drawn offscreen with zero overlap seams
        $cardCanvas = $this->createRoundedDarkCard($manager, $cardW, $cardH, $radius);
        $cardGd = $cardCanvas->core()->native();
        imagealphablending($cardGd, true);

        $cursorY = $padY;
        if ($contentHeight + (2 * $padY) > $cardH) {
            $cursorY = max(2, (int) floor(($cardH - $contentHeight) / 2));
        }

        foreach ($rows as $idx => $row) {
            $rowH = $rowHeights[$idx];
            if ($cursorY + $rowH > $cardH - 2 && $idx > 2) {
                break;
            }
            $this->drawCrispText($cardGd, $row['text'], $padX, $cursorY, $rowH, $row['font'], $row['size'], $row['color']);
            $cursorY += $rowH + $lineGap;
        }

        $image->place($cardCanvas, 'top-left', $cardX, $cardY);
    }

    private function createRoundedDarkCard(ImageManager $manager, int $width, int $height, int $radius)
    {
        $canvas = $manager->create($width, $height);
        $gd = $canvas->core()->native();

        imagealphablending($gd, false);
        imagesavealpha($gd, true);

        $transparent = imagecolorallocatealpha($gd, 0, 0, 0, 127);
        imagefill($gd, 0, 0, $transparent);

        // GD alpha: 0 = opaque, 127 = transparent. 0.80 opacity => 127 * (1 - 0.80) ≈ 25
        $bgColor = imagecolorallocatealpha($gd, 15, 23, 42, 25);
        $this->fillRoundedRectNoOverlap($gd, 0, 0, $width, $height, $radius, $bgColor);

        return $canvas;
    }

    private function buildMapPinBox(
        ImageManager $manager,
        int $width,
        int $height,
        int $radius,
        ?float $latitude,
        ?float $longitude
    ) {
        $canvas = $manager->create($width, $height);
        $gd = $canvas->core()->native();
        imagealphablending($gd, false);
        imagesavealpha($gd, true);
        imagefill($gd, 0, 0, imagecolorallocatealpha($gd, 0, 0, 0, 127));

        $pinX = (int) round($width / 2);
        $pinY = (int) round($height / 2);

        $tileApplied = false;
        if ($latitude !== null && $longitude !== null && (abs($latitude) >= 0.0001 || abs($longitude) >= 0.0001)) {
            $tileData = $this->fetchOsmTileAndOffset($latitude, $longitude);
            if ($tileData !== null) {
                try {
                    $tileImg = $manager->read($tileData['binary']);
                    $tileImg->cover($width, $height);
                    imagecopy($gd, $tileImg->core()->native(), 0, 0, 0, 0, $width, $height);
                    $pinMarginX = max(14, (int) round($width * 0.22));
                    $pinMarginTop = max(22, (int) round($height * 0.34));
                    $pinMarginBottom = max(14, (int) round($height * 0.20));
                    $pinX = max($pinMarginX, min($width - $pinMarginX, (int) round($tileData['frac_x'] * $width)));
                    $pinY = max($pinMarginTop, min($height - $pinMarginBottom, (int) round($tileData['frac_y'] * $height)));
                    $tileApplied = true;
                } catch (\Throwable) {
                    $tileApplied = false;
                }
            }
        }

        if (!$tileApplied) {
            $this->drawVectorMapBackground($gd, $width, $height);
        }

        $this->maskRoundedCorners($gd, $width, $height, $radius);

        imagealphablending($gd, true);
        $this->drawRedLocationPin($gd, $pinX, $pinY, min($width, $height));

        return $canvas;
    }

    /**
     * Fetch cached OSM static map tile (24h cache) and pin offset inside the tile.
     *
     * @return array{binary: string, frac_x: float, frac_y: float}|null
     */
    private function fetchOsmTileAndOffset(float $latitude, float $longitude): ?array
    {
        $z = self::STATIC_MAP_ZOOM;
        $n = pow(2, $z);
        $clampedLat = max(-85.0511, min(85.0511, $latitude));
        $xFloat = (($longitude + 180.0) / 360.0) * $n;
        $latRad = deg2rad($clampedLat);
        $yFloat = (1.0 - log(tan($latRad) + 1.0 / cos($latRad)) / M_PI) / 2.0 * $n;

        $xTile = (int) floor($xFloat);
        $yTile = (int) floor($yFloat);
        $fracX = max(0.0, min(1.0, $xFloat - $xTile));
        $fracY = max(0.0, min(1.0, $yFloat - $yTile));

        $cacheKey = "ztrack:geo:tile:{$z}:{$xTile}:{$yTile}";
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            $decoded = base64_decode($cached, true);
            if ($decoded !== false && $decoded !== '') {
                return ['binary' => $decoded, 'frac_x' => $fracX, 'frac_y' => $fracY];
            }
        }

        if (!$this->shouldPerformExternalGeoLookup()) {
            return null;
        }

        $url = "https://tile.openstreetmap.org/{$z}/{$xTile}/{$yTile}.png";
        $body = CircuitBreaker::call('osm_tiles', function () use ($url) {
            $response = $this->geoHttpClient('image/png,image/*;q=0.8')->get($url);
            if ($response->serverError()) {
                throw new \RuntimeException('OSM tile HTTP ' . $response->status());
            }

            return $response->successful() ? $response->body() : null;
        }, fn () => null, 2); // Fall back cleanly to crisp vector map graphic

        if (is_string($body) && $body !== '' && str_starts_with($body, "\x89PNG")) {
            Cache::put($cacheKey, base64_encode($body), now()->addHours(self::GEO_CACHE_TTL_HOURS));
            return ['binary' => $body, 'frac_x' => $fracX, 'frac_y' => $fracY];
        }

        return null;
    }

    private function drawVectorMapBackground($gd, int $width, int $height): void
    {
        $bg = imagecolorallocatealpha($gd, 226, 232, 240, 12); // soft light slate map canvas
        imagefilledrectangle($gd, 0, 0, $width, $height, $bg);

        $park = imagecolorallocatealpha($gd, 187, 247, 208, 15);
        imagefilledrectangle(
            $gd,
            (int) round($width * 0.56),
            (int) round($height * 0.12),
            (int) round($width * 0.90),
            (int) round($height * 0.46),
            $park
        );

        $water = imagecolorallocatealpha($gd, 191, 219, 254, 15);
        imagefilledrectangle(
            $gd,
            (int) round($width * 0.08),
            (int) round($height * 0.62),
            (int) round($width * 0.44),
            (int) round($height * 0.88),
            $water
        );

        imagealphablending($gd, true);
        $roadMajor = imagecolorallocatealpha($gd, 255, 255, 255, 0);
        $roadMinor = imagecolorallocatealpha($gd, 203, 213, 225, 0);

        imagesetthickness($gd, max(1, (int) round(min($width, $height) * 0.025)));
        imageline($gd, 0, (int) round($height * 0.30), $width, (int) round($height * 0.30), $roadMinor);
        imageline($gd, (int) round($width * 0.32), 0, (int) round($width * 0.32), $height, $roadMinor);
        imageline($gd, (int) round($width * 0.72), 0, (int) round($width * 0.72), $height, $roadMinor);

        imagesetthickness($gd, max(2, (int) round(min($width, $height) * 0.05)));
        imageline($gd, 0, (int) round($height * 0.55), $width, (int) round($height * 0.48), $roadMajor);
        imageline($gd, (int) round($width * 0.48), 0, (int) round($width * 0.52), $height, $roadMajor);

        imagesetthickness($gd, 1);
        imagealphablending($gd, false);
    }

    private function drawRedLocationPin($gd, int $cx, int $cy, int $boxMinDim): void
    {
        $r = max(5, (int) round($boxMinDim * 0.15));
        $headY = max($r + 2, $cy - (int) round($r * 0.85));
        $tipY = min($cy + (int) round($r * 1.15), $headY + (int) round($r * 2.15));

        $shadow = imagecolorallocatealpha($gd, 15, 23, 42, 75);
        imagefilledellipse($gd, $cx, $tipY + 1, (int) round($r * 1.3), max(3, (int) round($r * 0.45)), $shadow);

        $red = imagecolorallocatealpha($gd, 239, 68, 68, 0);
        $darkRed = imagecolorallocatealpha($gd, 153, 27, 27, 0);
        $white = imagecolorallocatealpha($gd, 255, 255, 255, 0);

        // Pin tail triangle
        $points = [
            $cx - (int) round($r * 0.88), $headY + (int) round($r * 0.35),
            $cx + (int) round($r * 0.88), $headY + (int) round($r * 0.35),
            $cx, $tipY,
        ];
        imagefilledpolygon($gd, $points, $red);

        // Pin circular head + outline + white inner dot
        imagefilledellipse($gd, $cx, $headY, $r * 2, $r * 2, $darkRed);
        imagefilledellipse($gd, $cx, $headY, max(4, ($r * 2) - 2), max(4, ($r * 2) - 2), $red);
        $innerD = max(3, (int) round($r * 0.8));
        imagefilledellipse($gd, $cx, $headY, $innerD, $innerD, $white);
    }

    private function fillRoundedRectNoOverlap($gd, int $x, int $y, int $w, int $h, int $r, int $color): void
    {
        $r = max(0, min($r, (int) floor($w / 2), (int) floor($h / 2)));
        if ($r <= 1) {
            imagefilledrectangle($gd, $x, $y, $x + $w - 1, $y + $h - 1, $color);
            return;
        }

        // Fill full rectangle first, then carve outside of 4 corners back to transparent
        imagefilledrectangle($gd, $x, $y, $x + $w - 1, $y + $h - 1, $color);
        $this->maskRoundedCorners($gd, $w, $h, $r);
    }

    private function maskRoundedCorners($gd, int $w, int $h, int $r): void
    {
        $r = max(0, min($r, (int) floor($w / 2), (int) floor($h / 2)));
        if ($r <= 1) {
            return;
        }

        $prevBlend = imagealphablending($gd, false);
        $transparent = imagecolorallocatealpha($gd, 0, 0, 0, 127);
        $rSq = $r * $r;

        $corners = [
            [0, 0, $r - 0.5, $r - 0.5],
            [$w - $r, 0, $w - $r - 0.5, $r - 0.5],
            [0, $h - $r, $r - 0.5, $h - $r - 0.5],
            [$w - $r, $h - $r, $w - $r - 0.5, $h - $r - 0.5],
        ];

        foreach ($corners as [$startX, $startY, $cx, $cy]) {
            for ($py = $startY; $py < $startY + $r; $py++) {
                for ($px = $startX; $px < $startX + $r; $px++) {
                    $dx = $px - $cx;
                    $dy = $py - $cy;
                    if (($dx * $dx + $dy * $dy) > $rSq) {
                        imagesetpixel($gd, $px, $py, $transparent);
                    }
                }
            }
        }

        imagealphablending($gd, $prevBlend);
    }

    private function drawCrispText($gd, string $text, int $x, int $topY, int $boxHeight, ?string $fontPath, float $size, array $rgb): void
    {
        $color = imagecolorallocatealpha($gd, $rgb[0], $rgb[1], $rgb[2], 0);
        if ($fontPath !== null && function_exists('imageftbbox') && function_exists('imagettftext')) {
            try {
                $bbox = @imageftbbox($size, 0, $fontPath, $text);
                $ascent = is_array($bbox) ? abs((int) $bbox[7]) : (int) round($size);
                $baselineY = $topY + min($boxHeight, $ascent);
                $drawn = @imagettftext($gd, $size, 0, $x, $baselineY, $color, $fontPath, $text);
                if ($drawn !== false) {
                    return;
                }
            } catch (\Throwable) {
                // Fall back to built-in GD bitmap font if FreeType fails
            }
        }

        $gdFont = $size >= 16 ? 4 : ($size >= 11 ? 3 : 2);
        $asciiText = str_replace('°', '', $text);
        imagestring($gd, $gdFont, $x, $topY, $asciiText, $color);
    }

    private function resolveFontPath(bool $bold): ?string
    {
        if (!function_exists('imageftbbox') || !function_exists('imagettftext')) {
            return null;
        }

        $candidates = $bold
            ? [
                base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf'),
                '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
                'C:\\Windows\\Fonts\\arialbd.ttf',
            ]
            : [
                base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf'),
                '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
                'C:\\Windows\\Fonts\\arial.ttf',
            ];

        foreach ($candidates as $path) {
            try {
                $real = realpath($path);
                if ($real !== false && is_file($real) && is_readable($real)) {
                    return $real;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    private function measureTextWidth(string $text, ?string $fontPath, float $size): int
    {
        if ($fontPath !== null && function_exists('imageftbbox')) {
            try {
                $bbox = @imageftbbox($size, 0, $fontPath, $text);
                if (is_array($bbox)) {
                    return (int) abs($bbox[4] - $bbox[6]);
                }
            } catch (\Throwable) {
                // Fall back to estimated monospace width
            }
        }

        return (int) ceil(mb_strlen($text) * $size * 0.62);
    }

    private function measureLineHeight(?string $fontPath, float $size): int
    {
        if ($fontPath !== null && function_exists('imageftbbox')) {
            try {
                $bbox = @imageftbbox($size, 0, $fontPath, 'Ag°');
                if (is_array($bbox)) {
                    return max(8, (int) abs($bbox[7] - $bbox[1]));
                }
            } catch (\Throwable) {
                // Fall back to estimated line height
            }
        }

        return max(8, (int) ceil($size * 1.25));
    }

    private function ensureSufficientImageMemory(): void
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '' || $limit === '-1') {
            return;
        }

        $value = (int) $limit;
        $unit = strtolower(substr($limit, -1));
        $bytes = match ($unit) {
            'g' => $value * 1024 * 1024 * 1024,
            'm' => $value * 1024 * 1024,
            'k' => $value * 1024,
            default => $value,
        };

        if ($bytes > 0 && $bytes < 512 * 1024 * 1024) {
            @ini_set('memory_limit', '512M');
        }
    }

    private function truncateToWidth(string $text, ?string $fontPath, float $size, int $maxWidth): string
    {
        if ($this->measureTextWidth($text, $fontPath, $size) <= $maxWidth) {
            return $text;
        }

        $trimmed = $text;
        while (mb_strlen($trimmed) > 4) {
            $trimmed = mb_substr($trimmed, 0, -1);
            $candidate = rtrim($trimmed) . '...';
            if ($this->measureTextWidth($candidate, $fontPath, $size) <= $maxWidth) {
                return $candidate;
            }
        }

        return $text;
    }

    /**
     * @return list<string>
     */
    private function wrapTextToWidth(string $text, ?string $fontPath, float $size, int $maxWidth, int $maxLines): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        if ($words === []) {
            return [''];
        }

        $lines = [];
        $current = '';

        foreach ($words as $idx => $word) {
            $candidate = $current === '' ? $word : ($current . ' ' . $word);
            if ($this->measureTextWidth($candidate, $fontPath, $size) <= $maxWidth) {
                $current = $candidate;
                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
                if (count($lines) >= $maxLines) {
                    $remaining = implode(' ', array_slice($words, $idx));
                    $lines[$maxLines - 1] = $this->truncateToWidth($lines[$maxLines - 1] . ' ' . $remaining, $fontPath, $size, $maxWidth);
                    return $lines;
                }
                $current = $word;
            } else {
                $lines[] = $this->truncateToWidth($word, $fontPath, $size, $maxWidth);
                if (count($lines) >= $maxLines) {
                    return $lines;
                }
                $current = '';
            }
        }

        if ($current !== '' && count($lines) < $maxLines) {
            $lines[] = $current;
        }

        return $lines !== [] ? $lines : [$this->truncateToWidth($text, $fontPath, $size, $maxWidth)];
    }

    private function geoHttpClient(string $accept)
    {
        $client = Http::withHeaders([
            'User-Agent' => 'ZtrackSolarApp/1.0',
            'Accept' => $accept,
            'Accept-Language' => 'en',
        ])->timeout(4)->connectTimeout(2);

        if (empty(ini_get('curl.cainfo')) && empty(ini_get('openssl.cafile'))) {
            $fallbackRoots = base_path('vendor/grpc/grpc/etc/roots.pem');
            if (is_file($fallbackRoots)) {
                $client = $client->withOptions(['verify' => $fallbackRoots]);
            }
        }

        return $client;
    }

    private function shouldPerformExternalGeoLookup(): bool
    {
        if (!app()->runningUnitTests()) {
            return true;
        }

        try {
            $factory = Http::getFacadeRoot();
            $prop = new \ReflectionProperty($factory, 'stubCallbacks');
            $stubs = $prop->getValue($factory);
            return $stubs instanceof \Illuminate\Support\Collection && $stubs->isNotEmpty();
        } catch (\Throwable) {
            return false;
        }
    }

    private function encodeUnderLimit($image): string
    {
        // Encode GPS-stamped photos as optimized WebP (starting at quality 80) to cut bandwidth ~60%
        $qualities = [80, 68, 56, 44, 34];
        $encoded = '';

        foreach ($qualities as $quality) {
            $encoded = (string) $image->toWebp(quality: $quality, strip: true);
            if (strlen($encoded) <= self::MAX_IMAGE_BYTES) {
                return $encoded;
            }
        }

        $image->scaleDown(width: 960, height: 960);
        foreach ([52, 40, 30] as $quality) {
            $encoded = (string) $image->toWebp(quality: $quality, strip: true);
            if (strlen($encoded) <= self::MAX_IMAGE_BYTES) {
                return $encoded;
            }
        }

        return $encoded;
    }
}
