<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;

class R2MediaService
{
    public const MAX_IMAGE_BYTES = 300 * 1024; // 300 KB strict target

    /**
     * Resolve Cloudflare R2 disk when configured or faked in tests; falls back to public locally.
     */
    public function disk(): string
    {
        $r2Config = config('filesystems.disks.r2', []);

        if (!empty($r2Config['bucket']) && !empty($r2Config['key'])) {
            return 'r2';
        }

        // Detect Storage::fake('r2') in tests where config remains unpopulated
        try {
            if (Storage::disk('r2')->getAdapter() instanceof \League\Flysystem\Local\LocalFilesystemAdapter) {
                return 'r2';
            }
        } catch (\Throwable) {
            // Unconfigured R2 disk locally; fall back cleanly below
        }

        $preferred = config('filesystems.default', 'local');
        if ($preferred === 's3' && !empty(config('filesystems.disks.s3.bucket')) && !empty(config('filesystems.disks.s3.key'))) {
            return 's3';
        }

        return 'public';
    }

    /**
     * Compress, draw the mandatory thin bottom GPS + IST datetime overlay bar, and upload to Cloudflare R2.
     *
     * @return array{path: string, url: string, size_kb: int, disk: string, stamp_text: string}
     */
    public function uploadGeoTaggedPhoto(
        UploadedFile $file,
        string $directory,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $stampLabel = null
    ): array {
        $manager = ImageManager::gd();
        $image = $manager->read($file->getRealPath());

        return $this->processAndUploadImage($image, $directory, $latitude, $longitude);
    }

    /**
     * Backward-compatible alias for uploadGeoTaggedPhoto.
     */
    public function storeCompressedImage(
        UploadedFile $file,
        string $directory,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $stampLabel = null
    ): array {
        return $this->uploadGeoTaggedPhoto($file, $directory, $latitude, $longitude, $stampLabel);
    }

    /**
     * Decode a base64 signature/image, add thin GPS + IST datetime bar cleanly, and upload to R2.
     *
     * @return array{path: string, url: string, size_kb: int, disk: string, stamp_text: string}
     */
    public function uploadStampedBase64Image(
        string $base64Data,
        string $directory,
        ?float $latitude = null,
        ?float $longitude = null
    ): array {
        $raw = $base64Data;
        if (str_contains($raw, ',')) {
            [, $raw] = explode(',', $raw, 2);
        }

        $binary = base64_decode($raw, true);
        if ($binary === false || $binary === '') {
            throw new \InvalidArgumentException('Invalid base64 image data.');
        }

        $manager = ImageManager::gd();
        $image = $manager->read($binary);

        return $this->processAndUploadImage($image, $directory, $latitude, $longitude);
    }

    /**
     * Upload a raw PDF (or non-image document) directly to Cloudflare R2.
     *
     * @return array{path: string, url: string, size_kb: int, mime_type: string, disk: string}
     */
    public function uploadRawFile(UploadedFile $file, string $directory): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'pdf');
        $filename = trim($directory, '/') . '/' . Str::uuid()->toString() . '.' . $ext;
        $disk = $this->disk();
        $contents = file_get_contents($file->getRealPath());

        Storage::disk($disk)->put($filename, $contents, ['visibility' => 'public']);

        return [
            'path' => $filename,
            'url' => $this->url($filename, $disk),
            'size_kb' => (int) max(1, ceil(strlen($contents) / 1024)),
            'mime_type' => $file->getMimeType() ?: 'application/pdf',
            'disk' => $disk,
        ];
    }

    /**
     * Backward-compatible alias for uploadRawFile.
     */
    public function storeRawFile(UploadedFile $file, string $directory): array
    {
        return $this->uploadRawFile($file, $directory);
    }

    /**
     * Upload generated PDF or binary payload directly to Cloudflare R2.
     *
     * @return array{path: string, url: string, size_kb: int, disk: string}
     */
    public function storeBinary(string $binary, string $path): array
    {
        $disk = $this->disk();
        Storage::disk($disk)->put($path, $binary, ['visibility' => 'public']);

        return [
            'path' => $path,
            'url' => $this->url($path, $disk),
            'size_kb' => (int) max(1, ceil(strlen($binary) / 1024)),
            'disk' => $disk,
        ];
    }

    /**
     * Upload either an image (with thin geotag overlay bar) or a PDF file to R2.
     *
     * @return array{path: string, url: string, size_kb: int, disk: string}
     */
    public function uploadPhotoOrPdf(
        UploadedFile $file,
        string $directory,
        ?float $latitude = null,
        ?float $longitude = null
    ): array {
        $mime = strtolower((string) $file->getMimeType());
        if (str_starts_with($mime, 'image/')) {
            return $this->uploadGeoTaggedPhoto($file, $directory, $latitude, $longitude);
        }

        return $this->uploadRawFile($file, $directory);
    }

    public function url(?string $path, ?string $disk = null): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $targetDisk = $disk ?? $this->disk();
        $resolved = Storage::disk($targetDisk)->url($path);

        if (str_starts_with($resolved, '/')) {
            return rtrim((string) config('app.url', 'http://localhost'), '/') . $resolved;
        }

        return $resolved;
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

        $parsedPath = (string) parse_url($urlOrPath, PHP_URL_PATH);
        $parsedPath = ltrim($parsedPath, '/');

        if (str_starts_with($parsedPath, 'storage/')) {
            return substr($parsedPath, strlen('storage/'));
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
     * Format the mandatory thin overlay text:
     * Lat: {latitude} | Lng: {longitude} | {DD-MMM-YYYY hh:mm:ss A} IST
     */
    public function formatGeoStampText(?float $latitude, ?float $longitude): string
    {
        $timestamp = now('Asia/Kolkata')->format('d-M-Y h:i:s A') . ' IST';
        $latStr = $latitude !== null ? number_format($latitude, 6, '.', '') : 'N/A';
        $lngStr = $longitude !== null ? number_format($longitude, 6, '.', '') : 'N/A';

        return sprintf('Lat: %s | Lng: %s | %s', $latStr, $lngStr, $timestamp);
    }

    private function processAndUploadImage($image, string $directory, ?float $latitude, ?float $longitude): array
    {
        $image->orient()->scaleDown(width: 1440, height: 1440);

        $stampText = $this->formatGeoStampText($latitude, $longitude);
        $this->applyThinGeoBar($image, $stampText);

        $binary = $this->encodeUnderLimit($image);
        $filename = trim($directory, '/') . '/' . Str::uuid()->toString() . '.jpg';
        $disk = $this->disk();

        Storage::disk($disk)->put($filename, $binary, ['visibility' => 'public']);

        return [
            'path' => $filename,
            'url' => $this->url($filename, $disk),
            'size_kb' => (int) max(1, ceil(strlen($binary) / 1024)),
            'disk' => $disk,
            'stamp_text' => $stampText,
        ];
    }

    /**
     * Draw a sleek, semi-transparent dark thin bar across the bottom edge displaying GPS + IST timestamp.
     */
    private function applyThinGeoBar($image, string $stampText): void
    {
        $width = max(1, $image->width());
        $height = max(1, $image->height());
        $barHeight = max(22, min(30, (int) round($height * 0.045)));
        $yStart = max(0, $height - $barHeight);

        $image->drawRectangle(0, $yStart, function ($rectangle) use ($width, $barHeight) {
            $rectangle->size($width, $barHeight);
            $rectangle->background('rgba(15, 23, 42, 0.78)');
        });

        $fontSize = $width >= 800 ? 4 : ($width >= 500 ? 3 : 2);
        $textY = min($height - 4, $yStart + (int) round($barHeight / 2));

        $image->text($stampText, 10, $textY, function ($font) use ($fontSize) {
            $font->color('#ffffff');
            $font->size($fontSize);
            $font->valign('middle');
        });
    }

    private function encodeUnderLimit($image): string
    {
        $qualities = [82, 70, 58, 46, 36];
        $encoded = '';

        foreach ($qualities as $quality) {
            $encoded = (string) $image->toJpeg(quality: $quality);
            if (strlen($encoded) <= self::MAX_IMAGE_BYTES) {
                return $encoded;
            }
        }

        $image->scaleDown(width: 960, height: 960);
        foreach ([55, 42, 32] as $quality) {
            $encoded = (string) $image->toJpeg(quality: $quality);
            if (strlen($encoded) <= self::MAX_IMAGE_BYTES) {
                return $encoded;
            }
        }

        return $encoded;
    }
}
