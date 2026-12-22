<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * NFR-PERF-02 & SP-06: Nén và thu nhỏ ảnh bìa sách khi upload (cạnh dài <= 800 px, <= 300 KB).
 */
class BookCoverImageService
{
    public const MAX_DIMENSION = 800;

    public const TARGET_MAX_BYTES = 307200;

    public const DIRECTORY = 'books';

    /** @var list<int> */
    private const QUALITY_STEPS = [82, 74, 66, 58, 50];

    public function __construct(
        private readonly MediaStorageService $mediaStorage = new MediaStorageService,
    ) {}

    public function store(UploadedFile $file, ?string $disk = null): string
    {
        if (! function_exists('imagecreatefromstring')) {
            return $this->storeOriginal($file, $disk);
        }

        $rawContent = $this->readUploadedContents($file);
        if ($rawContent === null) {
            return $this->storeOriginal($file, $disk);
        }

        $source = @imagecreatefromstring($rawContent);
        if (! $source instanceof GdImage) {
            return $this->storeOriginal($file, $disk);
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        [$targetWidth, $targetHeight] = $this->targetDimensions($sourceWidth, $sourceHeight);

        $extension = $this->detectSourceExtension($file);
        $encoded = $this->encodeWithSizeLimit($source, $sourceWidth, $sourceHeight, $targetWidth, $targetHeight, $extension);

        if ($encoded === null) {
            return $this->storeOriginal($file, $disk);
        }

        $path = self::DIRECTORY.'/'.Str::random(40).'.'.$encoded['extension'];
        $mimeType = match ($encoded['extension']) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return $this->mediaStorage->putBinary($path, $encoded['binary'], $mimeType, $disk);
    }

    private function storeOriginal(UploadedFile $file, ?string $disk): string
    {
        return $this->mediaStorage->storeUploadedFile($file, self::DIRECTORY, $disk);
    }

    private function readUploadedContents(UploadedFile $file): ?string
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            return null;
        }

        $contents = @file_get_contents($realPath);

        return is_string($contents) && $contents !== '' ? $contents : null;
    }

    /**
     * @return array{0: int<1, max>, 1: int<1, max>}
     */
    private function targetDimensions(int $width, int $height): array
    {
        $longest = max($width, $height);

        if ($longest <= self::MAX_DIMENSION) {
            return [max(1, $width), max(1, $height)];
        }

        $scale = self::MAX_DIMENSION / $longest;

        return [
            max(1, (int) round($width * $scale)),
            max(1, (int) round($height * $scale)),
        ];
    }

    private function detectSourceExtension(UploadedFile $file): string
    {
        $mime = strtolower((string) $file->getMimeType());
        if ($mime === 'image/png') {
            return 'png';
        }
        if ($mime === 'image/webp') {
            return 'webp';
        }
        if ($mime === 'image/jpeg' || $mime === 'image/jpg') {
            return 'jpg';
        }

        $ext = strtolower($file->getClientOriginalExtension());

        return in_array($ext, ['png', 'webp', 'jpg', 'jpeg'], true)
            ? ($ext === 'jpeg' ? 'jpg' : $ext)
            : 'jpg';
    }

    /**
     * @param  int<1, max>  $targetWidth
     * @param  int<1, max>  $targetHeight
     * @return array{extension: string, binary: string}|null
     */
    private function encodeWithSizeLimit(
        GdImage $source,
        int $sourceWidth,
        int $sourceHeight,
        int $targetWidth,
        int $targetHeight,
        string $preferredExtension,
    ): ?array {
        if ($preferredExtension === 'webp' && function_exists('imagewebp')) {
            $canvas = $this->resample($source, $sourceWidth, $sourceHeight, $targetWidth, $targetHeight, preserveAlpha: true);
            $webp = $this->encodeLossyWithCap($canvas, 'webp');
            if ($webp !== null) {
                return ['extension' => 'webp', 'binary' => $webp];
            }
        }

        if ($preferredExtension === 'png') {
            $alphaCanvas = $this->resample($source, $sourceWidth, $sourceHeight, $targetWidth, $targetHeight, preserveAlpha: true);
            $png = $this->captureOutput(static fn (): bool => imagepng($alphaCanvas, null, 8));
            if ($png !== null && strlen($png) <= self::TARGET_MAX_BYTES) {
                return ['extension' => 'png', 'binary' => $png];
            }

            if (function_exists('imagewebp')) {
                $webp = $this->encodeLossyWithCap($alphaCanvas, 'webp');
                if ($webp !== null && ($png === null || strlen($webp) < strlen($png))) {
                    return ['extension' => 'webp', 'binary' => $webp];
                }
            }
        }

        $jpegCanvas = $this->resample($source, $sourceWidth, $sourceHeight, $targetWidth, $targetHeight, preserveAlpha: false);
        $jpeg = $this->encodeLossyWithCap($jpegCanvas, 'jpg');

        return $jpeg !== null ? ['extension' => 'jpg', 'binary' => $jpeg] : null;
    }

    /**
     * @param  int<1, max>  $targetWidth
     * @param  int<1, max>  $targetHeight
     */
    private function resample(
        GdImage $source,
        int $sourceWidth,
        int $sourceHeight,
        int $targetWidth,
        int $targetHeight,
        bool $preserveAlpha,
    ): GdImage {
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if (! $canvas instanceof GdImage) {
            throw new RuntimeException('Could not allocate image canvas.');
        }

        if ($preserveAlpha) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefill($canvas, 0, 0, $transparent);
            }
        } else {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            if ($white !== false) {
                imagefill($canvas, 0, 0, $white);
            }
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);

        return $canvas;
    }

    private function encodeLossyWithCap(GdImage $canvas, string $format): ?string
    {
        $lastBinary = null;

        foreach (self::QUALITY_STEPS as $quality) {
            $binary = $format === 'webp' && function_exists('imagewebp')
                ? $this->captureOutput(static fn (): bool => imagewebp($canvas, null, $quality))
                : $this->captureOutput(static fn (): bool => imagejpeg($canvas, null, $quality));

            if ($binary === null) {
                continue;
            }

            $lastBinary = $binary;
            if (strlen($binary) <= self::TARGET_MAX_BYTES) {
                return $binary;
            }
        }

        return $lastBinary;
    }

    /**
     * @param  callable(): bool  $writer
     */
    private function captureOutput(callable $writer): ?string
    {
        ob_start();
        $ok = $writer();
        $output = ob_get_clean();

        return $ok && is_string($output) && $output !== '' ? $output : null;
    }
}
