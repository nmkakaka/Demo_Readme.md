<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Lưu trữ ảnh upload (bìa sách, ảnh đại diện):
 * - Trên Vercel (có BLOB_READ_WRITE_TOKEN): lưu vĩnh viễn lên Vercel Blob và trả URL CDN.
 * - Trên máy dev/test: giữ nguyên disk 'public' của Laravel.
 */
class MediaStorageService
{
    public function resolvedDisk(?string $disk = null): string
    {
        return $disk ?? (string) config('filesystems.media_disk', 'public');
    }

    public function usesVercelBlob(?string $disk = null): bool
    {
        return $this->resolvedDisk($disk) === 'vercel_blob'
            && filled(config('filesystems.disks.vercel_blob.token'));
    }

    public function putBinary(string $path, string $binary, string $mimeType, ?string $disk = null): string
    {
        $cleanPath = ltrim($path, '/');

        if ($this->usesVercelBlob($disk)) {
            $token = (string) config('filesystems.disks.vercel_blob.token');
            $apiUrl = rtrim((string) config('filesystems.disks.vercel_blob.api_url', 'https://blob.vercel-storage.com'), '/');
            $apiVersion = (string) config('filesystems.disks.vercel_blob.api_version', '7');

            $response = Http::timeout(20)
                ->withHeaders([
                    'Authorization' => 'Bearer '.$token,
                    'x-api-version' => $apiVersion,
                    'x-content-type' => $mimeType,
                    'x-add-random-suffix' => '0',
                    'x-vercel-blob-access' => (string) config('filesystems.disks.vercel_blob.access', 'public'),
                ])
                ->withBody($binary, $mimeType)
                ->put($apiUrl.'/'.$cleanPath);

            $url = $response->json('url');
            if (! $response->successful() || ! is_string($url) || $url === '') {
                throw new RuntimeException('Could not upload file to Vercel Blob: HTTP '.$response->status());
            }

            return $url;
        }

        $targetDisk = $this->resolvedDisk($disk);
        if (! Storage::disk($targetDisk)->put($cleanPath, $binary)) {
            throw new RuntimeException('Could not save uploaded file.');
        }

        return $cleanPath;
    }

    public function storeUploadedFile(UploadedFile $file, string $directory, ?string $disk = null): string
    {
        $cleanDirectory = trim($directory, '/');

        if ($this->usesVercelBlob($disk)) {
            $realPath = $file->getRealPath();
            if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
                throw new RuntimeException('Could not read uploaded file.');
            }

            $binary = @file_get_contents($realPath);
            if (! is_string($binary)) {
                throw new RuntimeException('Could not read uploaded file.');
            }

            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $extension = 'bin';
            }

            $mimeType = strtolower((string) ($file->getMimeType() ?: 'application/octet-stream'));
            $path = $cleanDirectory.'/'.Str::random(40).'.'.$extension;

            return $this->putBinary($path, $binary, $mimeType, $disk);
        }

        $targetDisk = $this->resolvedDisk($disk);
        $path = $file->store($cleanDirectory, $targetDisk);

        if ($path === false) {
            throw new RuntimeException('Could not save uploaded file.');
        }

        return $path;
    }

    public function delete(?string $pathOrUrl, ?string $disk = null): void
    {
        if (! is_string($pathOrUrl) || $pathOrUrl === '') {
            return;
        }

        if (str_starts_with($pathOrUrl, 'https://') || str_starts_with($pathOrUrl, 'http://')) {
            $host = (string) parse_url($pathOrUrl, PHP_URL_HOST);
            $token = (string) config('filesystems.disks.vercel_blob.token');

            if ($token === '' || ! str_contains($host, '.blob.vercel-storage.com')) {
                return;
            }

            $apiUrl = rtrim((string) config('filesystems.disks.vercel_blob.api_url', 'https://blob.vercel-storage.com'), '/');
            $apiVersion = (string) config('filesystems.disks.vercel_blob.api_version', '7');

            try {
                $response = Http::timeout(15)
                    ->withHeaders([
                        'Authorization' => 'Bearer '.$token,
                        'x-api-version' => $apiVersion,
                    ])
                    ->post($apiUrl.'/delete', [
                        'urls' => [$pathOrUrl],
                    ]);

                if (! $response->successful()) {
                    Log::warning('Failed to delete Vercel Blob object', [
                        'status' => $response->status(),
                        'url' => $pathOrUrl,
                    ]);
                }
            } catch (Throwable $exception) {
                Log::warning('Exception while deleting Vercel Blob object', [
                    'message' => $exception->getMessage(),
                    'url' => $pathOrUrl,
                ]);
            }

            return;
        }

        $normalized = str_starts_with($pathOrUrl, '/storage/')
            ? substr($pathOrUrl, strlen('/storage/'))
            : $pathOrUrl;

        $localDisk = $this->usesVercelBlob($disk) ? 'public' : $this->resolvedDisk($disk);
        Storage::disk($localDisk)->delete($normalized);
    }
}
