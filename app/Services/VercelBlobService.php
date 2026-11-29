<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class VercelBlobService
{
    private const UPLOAD_TIMEOUT = 180;

    public function put(string $path, string $contents, string $contentType = 'application/octet-stream'): string
    {
        $token = (string) config('services.vercel_blob.token', '');
        if ($token === '') {
            throw new RuntimeException('Vercel Blob token is not configured');
        }

        $baseUrl = rtrim((string) config('services.vercel_blob.base_url', 'https://blob.vercel-storage.com'), '/');
        $url = $baseUrl.'/'.ltrim($path, '/');

        $response = Http::withToken($token)
            ->withHeaders([
                'Content-Type' => $contentType,
                'x-blob-access' => 'public',
            ])
            ->connectTimeout(10)
            ->timeout(self::UPLOAD_TIMEOUT)
            ->put($url, $contents);

        if (! $response->successful()) {
            throw new RuntimeException('Vercel Blob upload failed: '.$response->status().' '.$response->body());
        }

        $blobUrl = (string) $response->json('url');
        if ($blobUrl === '') {
            throw new RuntimeException('Vercel Blob upload did not return a URL');
        }

        return $blobUrl;
    }
}
