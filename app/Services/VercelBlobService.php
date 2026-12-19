<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class VercelBlobService
{
    private const UPLOAD_TIMEOUT = 180;

    public function put(string $path, mixed $contents, string $contentType = 'application/octet-stream'): string
    {
        $token = (string) config('services.vercel_blob.token', '');
        if ($token === '') {
            throw new RuntimeException('Vercel Blob token is not configured');
        }

        $storeId = $this->storeId($token);
        $baseUrl = $this->baseUrl();
        $url = $baseUrl.'/?pathname='.rawurlencode(ltrim($path, '/'));

        if (\is_resource($contents)) {
            rewind($contents);
        }

        $request = Http::withToken($token)
            ->withHeaders([
                'x-vercel-blob-access' => 'public',
                'x-content-type' => $contentType,
                'x-ttl-days' => '1',
                'x-vercel-blob-store-id' => $storeId,
                'x-api-version' => '13',
                'x-api-blob-request-id' => $storeId.':'.now()->timestamp.':'.Str::uuid(),
                'x-api-blob-request-attempt' => '1',
            ])
            ->connectTimeout(10)
            ->timeout(self::UPLOAD_TIMEOUT)
            ->withBody($contents, 'application/octet-stream');

        $response = $request->put($url);

        if (! $response->successful()) {
            throw new RuntimeException('Vercel Blob upload failed: '.$response->status().' '.$response->body());
        }

        $blobUrl = (string) $response->json('url');
        if ($blobUrl === '') {
            throw new RuntimeException('Vercel Blob upload did not return a URL');
        }

        return $blobUrl;
    }

    public function delete(string $urlOrPath): bool
    {
        $token = (string) config('services.vercel_blob.token', '');
        $target = trim($urlOrPath);
        if ($token === '' || $target === '') {
            return false;
        }

        $storeId = $this->storeId($token);
        $baseUrl = $this->baseUrl();
        $response = Http::withToken($token)
            ->withHeaders([
                'x-vercel-blob-store-id' => $storeId,
                'x-api-version' => '13',
                'x-api-blob-request-id' => $storeId.':'.now()->timestamp.':'.Str::uuid(),
                'x-api-blob-request-attempt' => '1',
            ])
            ->connectTimeout(10)
            ->timeout(30)
            ->post($baseUrl.'/delete', [
                'urls' => [$target],
            ]);

        return $response->successful();
    }

    private function storeId(string $token): string
    {
        $storeId = explode('_', $token)[3] ?? '';
        if ($storeId === '') {
            throw new RuntimeException('Vercel Blob token does not contain a store ID');
        }

        return $storeId;
    }

    private function baseUrl(): string
    {
        $baseUrl = rtrim((string) config('services.vercel_blob.base_url', 'https://vercel.com/api/blob'), '/');

        return $baseUrl === 'https://blob.vercel-storage.com'
            ? 'https://vercel.com/api/blob'
            : $baseUrl;
    }
}
