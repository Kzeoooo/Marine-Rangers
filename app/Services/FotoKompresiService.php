<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FotoKompresiService
{
    public const MAX_DIMENSION = 1280;
    public const JPEG_QUALITY = 78;
    public const WEBP_QUALITY = 78;
    public const PNG_COMPRESSION = 8;

    /**
     * Kompres dan simpan file foto ke disk yang ditentukan, lalu kembalikan path relatifnya.
     */
    public function simpanTerompresi(
        UploadedFile $file,
        string $directory,
        string $disk = 'public',
        int $maxDimension = self::MAX_DIMENSION
    ): string {
        $directory = trim($directory, '/');

        if (! extension_loaded('gd')) {
            return $file->store($directory, $disk);
        }

        @ini_set('memory_limit', '256M');

        $realPath = $file->getRealPath();
        if (! $realPath) {
            return $file->store($directory, $disk);
        }

        $rawContent = @file_get_contents($realPath);
        if ($rawContent === false) {
            return $file->store($directory, $disk);
        }

        $sourceImage = @imagecreatefromstring($rawContent);
        if ($sourceImage === false) {
            return $file->store($directory, $disk);
        }

        $mimeType = $file->getMimeType() ?: (mime_content_type($realPath) ?: 'image/jpeg');

        // Perbaiki orientasi EXIF untuk file JPEG
        if (in_array($mimeType, ['image/jpeg', 'image/jpg'], true) && function_exists('exif_read_data')) {
            $sourceImage = $this->applyExifOrientation($realPath, $sourceImage);
        }

        $origWidth = imagesx($sourceImage);
        $origHeight = imagesy($sourceImage);

        if ($origWidth <= 0 || $origHeight <= 0) {
            imagedestroy($sourceImage);
            return $file->store($directory, $disk);
        }

        [$targetWidth, $targetHeight] = $this->hitungDimensiBaru($origWidth, $origHeight, $maxDimension);

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($canvas === false) {
            imagedestroy($sourceImage);
            return $file->store($directory, $disk);
        }

        // Pertahankan transparansi untuk PNG dan WebP
        if (in_array($mimeType, ['image/png', 'image/webp'], true)) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
        } else {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);
        }

        imagecopyresampled(
            $canvas,
            $sourceImage,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $origWidth,
            $origHeight
        );

        imagedestroy($sourceImage);

        [$extension, $binary] = $this->encodeGambar($canvas, $mimeType);
        imagedestroy($canvas);

        if ($binary === null) {
            return $file->store($directory, $disk);
        }

        $filename = Str::uuid()->toString() . '.' . $extension;
        $targetPath = $directory . '/' . $filename;

        Storage::disk($disk)->put($targetPath, $binary);

        return $targetPath;
    }

    /**
     * Hitung dimensi baru dengan menjaga rasio aspek dan batas sisi terpanjang.
     *
     * @return array{0: int, 1: int}
     */
    private function hitungDimensiBaru(int $width, int $height, int $maxDimension): array
    {
        if ($width <= $maxDimension && $height <= $maxDimension) {
            return [$width, $height];
        }

        if ($width >= $height) {
            $newWidth = $maxDimension;
            $newHeight = max(1, (int) round(($height * $maxDimension) / $width));
        } else {
            $newHeight = $maxDimension;
            $newWidth = max(1, (int) round(($width * $maxDimension) / $height));
        }

        return [$newWidth, $newHeight];
    }

    private function applyExifOrientation(string $filePath, \GdImage $image): \GdImage
    {
        $exif = @exif_read_data($filePath);
        $orientation = $exif['Orientation'] ?? 1;

        return match ((int) $orientation) {
            3 => imagerotate($image, 180, 0) ?: $image,
            6 => imagerotate($image, -90, 0) ?: $image,
            8 => imagerotate($image, 90, 0) ?: $image,
            default => $image,
        };
    }

    /**
     * Encode gambar hasil resize sesuai tipe MIME.
     *
     * @return array{0: string, 1: ?string}
     */
    private function encodeGambar(\GdImage $image, string $mimeType): array
    {
        ob_start();

        $encoded = match ($mimeType) {
            'image/png' => imagepng($image, null, self::PNG_COMPRESSION),
            'image/webp' => function_exists('imagewebp')
                ? imagewebp($image, null, self::WEBP_QUALITY)
                : imagejpeg($image, null, self::JPEG_QUALITY),
            default => imagejpeg($image, null, self::JPEG_QUALITY),
        };

        $output = ob_get_clean();

        if (! $encoded || $output === false || $output === '') {
            return ['jpg', null];
        }

        $ext = match ($mimeType) {
            'image/png' => 'png',
            'image/webp' => function_exists('imagewebp') ? 'webp' : 'jpg',
            default => 'jpg',
        };

        return [$ext, $output];
    }
}