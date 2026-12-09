<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class FacilityImageOptimizer
{
    private const MAX_DIMENSION = 1600;
    private const WEBP_QUALITY = 82;

    public function store(UploadedFile $upload, string $directory): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            throw new RuntimeException('The GD extension with WebP support is required to upload facility images.');
        }

        $contents = file_get_contents($upload->getRealPath());
        $image = $contents === false ? false : imagecreatefromstring($contents);
        if ($image === false) {
            throw new RuntimeException('The uploaded facility image could not be decoded.');
        }

        try {
            $width = imagesx($image);
            $height = imagesy($image);
            $scale = min(1, self::MAX_DIMENSION / max($width, $height));
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));
            $optimized = imagecreatetruecolor($targetWidth, $targetHeight);
            if ($optimized === false) {
                throw new RuntimeException('The uploaded facility image could not be resized.');
            }

            imagealphablending($optimized, false);
            imagesavealpha($optimized, true);
            imagefill($optimized, 0, 0, imagecolorallocatealpha($optimized, 0, 0, 0, 127));
            imagecopyresampled($optimized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

            ob_start();
            $encoded = imagewebp($optimized, null, self::WEBP_QUALITY);
            $webp = ob_get_clean();
            imagedestroy($optimized);

            if (! $encoded || $webp === false || $webp === '') {
                throw new RuntimeException('The uploaded facility image could not be optimized.');
            }

            $path = trim($directory, '/') . '/' . bin2hex(random_bytes(20)) . '.webp';
            if (! Storage::disk('public')->put($path, $webp)) {
                throw new RuntimeException('The optimized facility image could not be saved.');
            }

            return $path;
        } finally {
            imagedestroy($image);
        }
    }
}
