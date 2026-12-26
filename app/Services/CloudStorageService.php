<?php

namespace App\Services;

use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class CloudStorageService
{
    private const B2_AUTH_ENDPOINT = 'https://api.backblazeb2.com/b2api/v2/b2_authorize_account';
    private const AUTH_CACHE_KEY = 'flat_kharch_b2_auth_session';
    private const AUTH_CACHE_SECONDS = 72000;

    public function usesBackblaze(): bool
    {
        if (strtolower((string) config('filesystems.upload_driver', 'local')) !== 'b2') {
            return false;
        }

        return $this->hasBackblazeCredentials();
    }

    public function hasBackblazeCredentials(): bool
    {
        $keyId = trim((string) config('filesystems.disks.b2.key_id'));
        $applicationKey = trim((string) config('filesystems.disks.b2.application_key'));
        $bucketName = trim((string) config('filesystems.disks.b2.bucket_name'));

        return $keyId !== '' && $applicationKey !== '' && $bucketName !== '';
    }

    public function storeUploadedFile(
        UploadedFile $file,
        string $directory,
        string $prefix,
        array $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'pdf'],
        ?string $errorMessage = null
    ): string {
        $extension = strtolower($file->getClientOriginalExtension());
        $mimeType = strtolower((string) $file->getMimeType());
        $normalizedAllowed = array_map('strtolower', $allowedExtensions);

        if ($extension === 'webp' || $mimeType === 'image/webp' || !in_array($extension, $normalizedAllowed, true)) {
            throw new Exception($errorMessage ?? 'Allowed file types: ' . implode(', ', $normalizedAllowed) . '.', 422);
        }

        $filename = $prefix . '_' . date('Ymd_His') . '_' . Str::random(8) . '.' . $extension;
        $normalizedDirectory = trim(str_replace('\\', '/', $directory), '/');

        if ($this->usesBackblaze()) {
            $objectKey = $normalizedDirectory . '/' . $filename;
            $this->uploadToBackblaze($file, $objectKey, $mimeType ?: 'application/octet-stream');

            return $filename;
        }

        $destinationPath = public_path($normalizedDirectory);
        if (!File::isDirectory($destinationPath)) {
            File::makeDirectory($destinationPath, 0755, true);
        }

        $file->move($destinationPath, $filename);

        return $filename;
    }

    public function getFileUrl(string $directory, ?string $storedValue): string
    {
        $trimmed = trim((string) $storedValue);
        if ($trimmed === '') {
            return '';
        }

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        $normalizedDirectory = trim(str_replace('\\', '/', $directory), '/');
        $relativePath = ltrim(str_replace('\\', '/', $trimmed), '/');

        if (!str_contains($relativePath, '/')) {
            $relativePath = $normalizedDirectory . '/' . $relativePath;
        }

        if (File::exists(public_path($relativePath))) {
            return asset($relativePath);
        }

        if ($this->usesBackblaze()) {
            $signedUrl = $this->getBackblazeSignedUrl($relativePath);
            if ($signedUrl !== '') {
                return $signedUrl;
            }
        }

        return asset($relativePath);
    }

    public function deleteFile(string $directory, ?string $storedValue): void
    {
        $trimmed = trim((string) $storedValue);
        if ($trimmed === '') {
            return;
        }

        $normalizedDirectory = trim(str_replace('\\', '/', $directory), '/');
        $relativePath = ltrim(str_replace('\\', '/', $trimmed), '/');

        if (!str_contains($relativePath, '/')) {
            $relativePath = $normalizedDirectory . '/' . $relativePath;
        }

        $localPath = public_path($relativePath);
        if (File::exists($localPath)) {
            File::delete($localPath);
        }

        if ($this->usesBackblaze()) {
            $this->deleteFromBackblaze($relativePath);
        }
    }

    private function authorizeBackblaze(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::AUTH_CACHE_KEY);
        }

        return Cache::remember(self::AUTH_CACHE_KEY, self::AUTH_CACHE_SECONDS, function () {
            $keyId = trim((string) config('filesystems.disks.b2.key_id'));
            $applicationKey = trim((string) config('filesystems.disks.b2.application_key'));
            $timeout = max(5, (int) config('filesystems.disks.b2.timeout', 20));

            $response = Http::timeout($timeout)
                ->withBasicAuth($keyId, $applicationKey)
                ->get(self::B2_AUTH_ENDPOINT);

            if (!$response->successful()) {
                throw new Exception('Unable to authorize cloud storage.');
            }

            $data = $response->json();
            $configuredBucketId = trim((string) config('filesystems.disks.b2.bucket_id'));
            $bucketId = $configuredBucketId !== '' ? $configuredBucketId : (string) ($data['allowed']['bucketId'] ?? '');

            if (empty($data['apiUrl']) || empty($data['authorizationToken']) || empty($data['downloadUrl']) || $bucketId === '') {
                throw new Exception('Incomplete cloud storage configuration.');
            }

            return [
                'apiUrl'             => rtrim((string) $data['apiUrl'], '/'),
                'authorizationToken' => (string) $data['authorizationToken'],
                'downloadUrl'        => rtrim((string) $data['downloadUrl'], '/'),
                'bucketId'           => $bucketId,
            ];
        });
    }

    private function uploadToBackblaze(UploadedFile $file, string $objectKey, string $contentType, bool $retried = false): void
    {
        $auth = $this->authorizeBackblaze($retried);
        $timeout = max(10, (int) config('filesystems.disks.b2.timeout', 20));

        $uploadUrlResponse = Http::timeout($timeout)
            ->withHeaders(['Authorization' => $auth['authorizationToken']])
            ->post($auth['apiUrl'] . '/b2api/v2/b2_get_upload_url', [
                'bucketId' => $auth['bucketId'],
            ]);

        if ($uploadUrlResponse->status() === 401 && !$retried) {
            $this->uploadToBackblaze($file, $objectKey, $contentType, true);
            return;
        }

        if (!$uploadUrlResponse->successful()) {
            throw new Exception('Unable to prepare cloud file upload.');
        }

        $uploadMeta = $uploadUrlResponse->json();
        $uploadUrl = (string) ($uploadMeta['uploadUrl'] ?? '');
        $uploadToken = (string) ($uploadMeta['authorizationToken'] ?? '');

        if ($uploadUrl === '' || $uploadToken === '') {
            throw new Exception('Cloud storage upload endpoint is unavailable.');
        }

        $fileContents = file_get_contents($file->getRealPath());
        if ($fileContents === false) {
            throw new Exception('Unable to read uploaded file.');
        }

        $uploadResponse = Http::timeout($timeout)
            ->withHeaders([
                'Authorization'      => $uploadToken,
                'X-Bz-File-Name'     => $this->encodeObjectKey($objectKey),
                'Content-Type'       => $contentType,
                'X-Bz-Content-Sha1'  => sha1($fileContents),
            ])
            ->withBody($fileContents, $contentType)
            ->post($uploadUrl);

        if (!$uploadResponse->successful()) {
            if ($uploadResponse->status() === 401 && !$retried) {
                $this->uploadToBackblaze($file, $objectKey, $contentType, true);
                return;
            }

            throw new Exception('Failed to upload file to cloud storage.');
        }

        Cache::forget($this->signedUrlCacheKey($objectKey));
    }

    private function getBackblazeSignedUrl(string $objectKey, bool $retried = false): string
    {
        $ttl = max(300, (int) config('filesystems.disks.b2.signed_url_ttl', 3600));
        $cacheTtl = max(60, $ttl - 300);
        $cacheKey = $this->signedUrlCacheKey($objectKey);

        if (!$retried) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        try {
            $auth = $this->authorizeBackblaze($retried);
            $bucketName = trim((string) config('filesystems.disks.b2.bucket_name'));
            $timeout = max(5, (int) config('filesystems.disks.b2.timeout', 20));

            $response = Http::timeout($timeout)
                ->withHeaders(['Authorization' => $auth['authorizationToken']])
                ->post($auth['apiUrl'] . '/b2api/v2/b2_get_download_authorization', [
                    'bucketId'               => $auth['bucketId'],
                    'fileNamePrefix'         => $objectKey,
                    'validDurationInSeconds' => $ttl,
                ]);

            if ($response->status() === 401 && !$retried) {
                return $this->getBackblazeSignedUrl($objectKey, true);
            }

            if (!$response->successful()) {
                return '';
            }

            $downloadToken = (string) ($response->json('authorizationToken') ?? '');
            if ($downloadToken === '') {
                return '';
            }

            $encodedBucket = rawurlencode($bucketName);
            $encodedKey = $this->encodeObjectKey($objectKey);
            $signedUrl = "{$auth['downloadUrl']}/file/{$encodedBucket}/{$encodedKey}?Authorization=" . rawurlencode($downloadToken);

            Cache::put($cacheKey, $signedUrl, $cacheTtl);

            return $signedUrl;
        } catch (Throwable $exception) {
            Log::warning('Cloud storage signed URL failed.', [
                'object_key' => $objectKey,
                'error'      => $exception->getMessage(),
            ]);

            return '';
        }
    }

    private function deleteFromBackblaze(string $objectKey, bool $retried = false): void
    {
        try {
            $auth = $this->authorizeBackblaze($retried);
            $timeout = max(5, (int) config('filesystems.disks.b2.timeout', 20));

            $listResponse = Http::timeout($timeout)
                ->withHeaders(['Authorization' => $auth['authorizationToken']])
                ->post($auth['apiUrl'] . '/b2api/v2/b2_list_file_versions', [
                    'bucketId'      => $auth['bucketId'],
                    'prefix'        => $objectKey,
                    'startFileName' => $objectKey,
                    'maxFileCount'  => 10,
                ]);

            if ($listResponse->status() === 401 && !$retried) {
                $this->deleteFromBackblaze($objectKey, true);
                return;
            }

            if (!$listResponse->successful()) {
                return;
            }

            $files = $listResponse->json('files') ?? [];
            foreach ($files as $entry) {
                if (($entry['fileName'] ?? '') !== $objectKey || empty($entry['fileId'])) {
                    continue;
                }

                Http::timeout($timeout)
                    ->withHeaders(['Authorization' => $auth['authorizationToken']])
                    ->post($auth['apiUrl'] . '/b2api/v2/b2_delete_file_version', [
                        'fileName' => $objectKey,
                        'fileId'   => $entry['fileId'],
                    ]);
            }

            Cache::forget($this->signedUrlCacheKey($objectKey));
        } catch (Throwable $exception) {
            Log::warning('Cloud storage delete failed.', [
                'object_key' => $objectKey,
                'error'      => $exception->getMessage(),
            ]);
        }
    }

    private function encodeObjectKey(string $objectKey): string
    {
        return implode('/', array_map('rawurlencode', explode('/', ltrim($objectKey, '/'))));
    }

    private function signedUrlCacheKey(string $objectKey): string
    {
        return 'flat_kharch_b2_url_' . md5($objectKey);
    }
}
