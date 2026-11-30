<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;

class MediaStorageService
{
    public const MAX_IMAGE_BYTES = 300 * 1024; // 300 KB strict target

    /**
     * Resolve storage disk: uses Cloudflare R2 when configured, falls back to public disk locally/in tests.
     */
    public function disk(): string
    {
        $preferred = config('filesystems.default', 'local');
        if ($preferred === 'r2' && !empty(config('filesystems.disks.r2.bucket')) && !empty(config('filesystems.disks.r2.key'))) {
            return 'r2';
        }

        if ($preferred === 's3' && !empty(config('filesystems.disks.s3.bucket')) && !empty(config('filesystems.disks.s3.key'))) {
            return 's3';
        }

        return 'public';
    }

    /**
     * Compress and optionally geo-stamp an uploaded image to JPEG <= 300 KB.
     *
     * @return array{path: string, url: string, size_kb: int, disk: string}
     */
    public function storeCompressedImage(
        UploadedFile $file,
        string $directory,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $stampLabel = null
    ): array {
        $manager = ImageManager::gd();
        $image = $manager->read($file->getRealPath());

        // Auto-orient and constrain dimensions for consistent mobile/web sizing
        $image->orient()->scaleDown(width: 1440, height: 1440);

        if ($latitude !== null && $longitude !== null) {
            $this->applyGeoStamp($image, $latitude, $longitude, $stampLabel);
        }

        $binary = $this->encodeUnderLimit($image);
        $filename = trim($directory, '/') . '/' . Str::uuid()->toString() . '.jpg';
        $disk = $this->disk();

        Storage::disk($disk)->put($filename, $binary, ['visibility' => 'public']);

        return [
            'path' => $filename,
            'url' => $this->url($filename, $disk),
            'size_kb' => (int) max(1, ceil(strlen($binary) / 1024)),
            'disk' => $disk,
        ];
    }

    /**
     * Store a document (PDF/image/signature) or voice note cleanly.
     *
     * @return array{path: string, url: string, size_kb: int, mime_type: string, disk: string}
     */
    public function storeRawFile(UploadedFile $file, string $directory): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $filename = trim($directory, '/') . '/' . Str::uuid()->toString() . '.' . $ext;
        $disk = $this->disk();
        $contents = file_get_contents($file->getRealPath());

        Storage::disk($disk)->put($filename, $contents, ['visibility' => 'public']);

        return [
            'path' => $filename,
            'url' => $this->url($filename, $disk),
            'size_kb' => (int) max(1, ceil(strlen($contents) / 1024)),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'disk' => $disk,
        ];
    }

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

    public function url(?string $path, ?string $disk = null): ?string
    {
        if (empty($path)) {
            return null;
        }

        $targetDisk = $disk ?? $this->disk();

        return Storage::disk($targetDisk)->url($path);
    }

    public function delete(?string $path, ?string $disk = null): void
    {
        if (empty($path)) {
            return;
        }

        $targetDisk = $disk ?? $this->disk();
        if (Storage::disk($targetDisk)->exists($path)) {
            Storage::disk($targetDisk)->delete($path);
        }
    }

    private function applyGeoStamp($image, float $latitude, float $longitude, ?string $label): void
    {
        $width = $image->width();
        $height = $image->height();
        $bandHeight = 44;
        $yStart = max(0, $height - $bandHeight);

        $image->drawRectangle(0, $yStart, function ($rectangle) use ($width, $bandHeight) {
            $rectangle->size($width, $bandHeight);
            $rectangle->background('rgba(15, 23, 42, 0.78)');
        });

        $timestamp = now('Asia/Kolkata')->format('d M Y, h:i A') . ' IST';
        $gpsText = sprintf('GPS: %.5f, %.5f | %s', $latitude, $longitude, $timestamp);
        $line1 = $label ? ('ZTRACK | ' . strtoupper($label)) : 'ZTRACK ENERGY VERIFIED';

        $image->text($line1, 12, min($height - 24, $yStart + 14), function ($font) {
            $font->color('#facc15');
            $font->size(3);
        });

        $image->text($gpsText, 12, min($height - 8, $yStart + 30), function ($font) {
            $font->color('#ffffff');
            $font->size(2);
        });
    }

    private function encodeUnderLimit($image): string
    {
        $qualities = [82, 70, 58, 46, 36];
        $encoded = null;

        foreach ($qualities as $quality) {
            $encoded = (string) $image->toJpeg(quality: $quality);
            if (strlen($encoded) <= self::MAX_IMAGE_BYTES) {
                return $encoded;
            }
        }

        // If still above 300KB, scale down dimensions and re-encode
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
