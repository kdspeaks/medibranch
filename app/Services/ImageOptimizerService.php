<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ImageOptimizerService
{
    /** @var list<string> */
    public const ACCEPTED_MIME_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

    /**
     * Resize and compress an uploaded raster image to WebP. The file is always
     * re-encoded, so nothing uploaded (e.g. SVG with embedded script) is stored as-is.
     *
     * @throws InvalidArgumentException when the file is not a decodable raster image
     */
    public function optimizeAndStore(
        UploadedFile $file,
        string $directory = 'manufacturers/logos',
        int $maxWidth = 200,
        int $maxHeight = 200,
        int $quality = 80,
        string $disk = 'public'
    ): string {
        if (! in_array($file->getMimeType(), self::ACCEPTED_MIME_TYPES, true)) {
            throw new InvalidArgumentException('Only PNG, JPEG, WebP or GIF images can be uploaded.');
        }

        $realPath = $file->getRealPath();
        $content = $realPath ? file_get_contents($realPath) : null;
        $sourceImage = $content ? @imagecreatefromstring($content) : false;

        if (! $sourceImage) {
            throw new InvalidArgumentException('The uploaded file is not a valid image.');
        }

        $origWidth = imagesx($sourceImage);
        $origHeight = imagesy($sourceImage);

        // Keep original dimensions if smaller, otherwise scale down preserving aspect ratio
        $ratio = min($maxWidth / max($origWidth, 1), $maxHeight / max($origHeight, 1), 1.0);
        $targetWidth = max(1, (int) round($origWidth * $ratio));
        $targetHeight = max(1, (int) round($origHeight * $ratio));

        $targetImage = imagecreatetruecolor($targetWidth, $targetHeight);

        // Preserve alpha transparency for PNG / WebP / GIF
        imagealphablending($targetImage, false);
        imagesavealpha($targetImage, true);
        $transparent = imagecolorallocatealpha($targetImage, 255, 255, 255, 127);
        imagefilledrectangle($targetImage, 0, 0, $targetWidth, $targetHeight, $transparent);

        imagecopyresampled(
            $targetImage,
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

        $filename = Str::uuid().'.webp';
        $relativePath = trim($directory, '/').'/'.$filename;

        // Output to buffer as compressed WebP
        ob_start();
        imagewebp($targetImage, null, $quality);
        $webpData = ob_get_clean();

        imagedestroy($sourceImage);
        imagedestroy($targetImage);

        Storage::disk($disk)->put($relativePath, $webpData);

        return $relativePath;
    }
}
