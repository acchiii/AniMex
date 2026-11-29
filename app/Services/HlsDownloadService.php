<?php

namespace App\Services;

use App\Models\EpisodeSource;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class HlsDownloadService
{
    private const REQUEST_TIMEOUT = 240;

    private const MAX_SEGMENTS = 3000;

    private const MAX_BYTES = 1073741824;

    private array $metadata = [];

    private ?string $playlistKey = null;

    private array $wrapperOffsets = [];

    private array $headers = [];

    public function build(EpisodeSource $source)
    {
        @set_time_limit(0);

        if ($source->type !== 'hls') {
            throw new RuntimeException('Only HLS sources can be downloaded');
        }

        $sourceUrl = (string) $source->url;
        if (! $this->isValidUrl($sourceUrl)) {
            throw new RuntimeException('Invalid source URL');
        }

        $this->metadata = is_array($source->metadata) ? $source->metadata : [];
        $this->playlistKey = $this->metadata['playlist_key'] ?? null;
        $this->wrapperOffsets = is_array($this->metadata['wrapper_offsets'] ?? null)
            ? $this->metadata['wrapper_offsets']
            : [];

        $client = $this->client($source);
        $playlistUrl = $sourceUrl;
        $playlist = $this->decodePlaylist($this->fetchBody($client, $playlistUrl));
        $variant = $this->bestVariant($playlist);
        if ($variant !== null) {
            $masterBaseUrl = rtrim(dirname($playlistUrl), '/');
            $playlistUrl = $this->resolveUrl($masterBaseUrl, $variant);
            $playlist = $this->decodePlaylist($this->fetchBody($client, $playlistUrl));
        }

        if (! str_contains($playlist, '#EXTM3U')) {
            throw new RuntimeException('Invalid HLS playlist');
        }

        $baseUrl = rtrim(dirname($playlistUrl), '/');
        $key = null;
        $iv = null;
        $keyHasIv = false;
        $segmentUrls = [];

        foreach (preg_split('/\r\n|\n|\r/', $playlist) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if (str_starts_with($line, '#EXT-X-KEY')) {
                [$key, $iv] = $this->parseKey($client, $line, $baseUrl, 0);
                $keyHasIv = preg_match('/IV=0x[0-9a-f]+/i', $line) === 1;

                continue;
            }

            if (str_starts_with($line, '#')) {
                continue;
            }

            $segmentUrls[] = $this->resolveUrl($baseUrl, $line);
        }

        if (count($segmentUrls) > self::MAX_SEGMENTS) {
            throw new RuntimeException('HLS playlist exceeds the download segment limit');
        }

        $output = fopen('php://temp', 'w+');
        if ($output === false) {
            throw new RuntimeException('Unable to allocate download buffer');
        }

        $segments = 0;
        $bytes = 0;
        $chunkSize = 12;
        foreach (array_chunk($segmentUrls, $chunkSize) as $chunkIndex => $chunk) {
            $bodies = $this->fetchSegmentBatch($client, $chunk, $key, $iv, $keyHasIv, $chunkIndex * $chunkSize);
            foreach ($chunk as $index => $segmentUrl) {
                $body = $bodies[$index] ?? null;
                if (! is_string($body) || ! $this->isTsPayload($body)) {
                    fclose($output);
                    throw new RuntimeException('Invalid HLS segment payload: '.$segmentUrl);
                }

                if ($bytes + strlen($body) > self::MAX_BYTES) {
                    fclose($output);
                    throw new RuntimeException('HLS download exceeds the size limit');
                }

                fwrite($output, $body);
                $bytes += strlen($body);
                $segments++;
            }
        }

        if ($segments === 0) {
            fclose($output);
            throw new RuntimeException('No HLS segments were downloaded');
        }

        rewind($output);

        return $output;
    }

    private function client(EpisodeSource $source): PendingRequest
    {
        $baseUrl = dirname((string) $source->url);
        $storedHeaders = is_array($source->headers) ? $source->headers : [];
        $defaultHeaders = [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
            'Accept' => '*/*',
            'Accept-Language' => 'en-US,en;q=0.9',
            'Referer' => $baseUrl.'/',
        ];
        if (! empty($storedHeaders['Referer'])) {
            $defaultHeaders['Referer'] = $storedHeaders['Referer'];
        } elseif (! empty($storedHeaders['referer'])) {
            $defaultHeaders['Referer'] = $storedHeaders['referer'];
        }

        $this->headers = array_merge($defaultHeaders, $storedHeaders);

        return Http::withHeaders($this->headers)
            ->connectTimeout(10)
            ->timeout(self::REQUEST_TIMEOUT);
    }

    private function fetchBody(PendingRequest $client, string $url): string
    {
        $response = $client->get($url);
        if (! $response->successful()) {
            if ($response->status() === 403 && str_contains($response->body(), 'Invalid token')) {
                throw new RuntimeException('Source expired');
            }

            throw new RuntimeException('HLS request failed: '.$response->status());
        }

        return $response->body();
    }

    private function fetchSegmentBatch(PendingRequest $client, array $urls, ?string $key, ?string $iv, bool $keyHasIv, int $startSequence): array
    {
        $responses = Http::pool(function ($pool) use ($urls) {
            foreach ($urls as $index => $url) {
                $pool->as((string) $index)
                    ->withHeaders($this->headers)
                    ->connectTimeout(20)
                    ->timeout(self::REQUEST_TIMEOUT)
                    ->get($url);
            }
        });

        $bodies = [];
        foreach ($urls as $index => $url) {
            $response = $responses[(string) $index] ?? null;
            if ($response && $response->successful()) {
                $body = $response->body();
            } else {
                try {
                    $body = $this->fetchBody($client, $this->normalizeSegmentUrl($url));
                } catch (Throwable $e) {
                    throw new RuntimeException('Unable to download HLS segment: '.$url);
                }
            }

            $body = $this->unwrapPayload($body, $this->wrapperOffsets['segment'] ?? null, "\x47");
            $segmentIv = $key !== null && ! $keyHasIv
                ? pack('N4', 0, 0, 0, $startSequence + $index)
                : $iv;
            if ($key !== null) {
                if ($segmentIv === null || strlen($body) % 16 !== 0) {
                    throw new RuntimeException('Unable to decrypt HLS segment: '.$url);
                }
                $body = openssl_decrypt($body, 'aes-128-cbc', $key, OPENSSL_RAW_DATA, $segmentIv);
                if ($body === false) {
                    throw new RuntimeException('Unable to decrypt HLS segment: '.$url);
                }
            }

            $bodies[$index] = $body;
        }

        return $bodies;
    }

    private function fetchSegment(PendingRequest $client, string $url, ?string $key, ?string $iv): string
    {
        $normalized = $this->normalizeSegmentUrl($url);
        $candidates = $key !== null
            ? array_values(array_unique([$url, $normalized]))
            : array_values(array_unique([$normalized, $url]));

        foreach ($candidates as $candidate) {
            try {
                $body = $this->unwrapPayload($this->fetchBody($client, $candidate), $this->wrapperOffsets['segment'] ?? null, "\x47");
                if ($key !== null) {
                    if ($iv === null || strlen($body) % 16 !== 0) {
                        continue;
                    }
                    $body = openssl_decrypt($body, 'aes-128-cbc', $key, OPENSSL_RAW_DATA, $iv);
                    if ($body === false) {
                        continue;
                    }
                }

                if ($this->isTsPayload($body)) {
                    return $body;
                }
            } catch (Throwable $e) {
                continue;
            }
        }

        throw new RuntimeException('Unable to download HLS segment: '.$url);
    }

    private function parseKey(PendingRequest $client, string $line, string $baseUrl, int $sequence): array
    {
        if (preg_match('/METHOD=([^,\s]+)/i', $line, $matches) !== 1) {
            return [null, null];
        }

        $method = strtoupper($matches[1]);
        if ($method === 'NONE') {
            return [null, null];
        }

        if ($method !== 'AES-128') {
            throw new RuntimeException('Unsupported HLS encryption method');
        }

        if (preg_match('/URI="([^"]+)"/i', $line, $matches) !== 1
            && preg_match('/URI=([^,\s]+)/i', $line, $matches) !== 1) {
            throw new RuntimeException('HLS key URI is missing');
        }

        $key = $this->fetchBody($client, $this->resolveUrl($baseUrl, $matches[1]));
        if (strlen($key) !== 16) {
            throw new RuntimeException('Invalid HLS key');
        }

        if (preg_match('/IV=0x([0-9a-f]+)/i', $line, $matches) === 1) {
            $hex = str_pad($matches[1], 32, '0', STR_PAD_LEFT);
            $iv = hex2bin($hex);
            if ($iv === false) {
                throw new RuntimeException('Invalid HLS key IV');
            }
        } else {
            $iv = pack('N4', 0, 0, 0, $sequence);
        }

        return [$key, $iv];
    }

    private function bestVariant(string $playlist): ?string
    {
        if (! str_contains($playlist, '#EXT-X-STREAM-INF')) {
            return null;
        }

        $lines = preg_split('/\r\n|\n|\r/', $playlist) ?: [];
        $bestUrl = null;
        $bestBandwidth = PHP_INT_MAX;
        foreach ($lines as $index => $line) {
            if (! str_starts_with($line, '#EXT-X-STREAM-INF')) {
                continue;
            }

            $bandwidth = 0;
            if (preg_match('/BANDWIDTH=(\d+)/i', $line, $matches) === 1) {
                $bandwidth = (int) $matches[1];
            }

            for ($next = $index + 1, $count = count($lines); $next < $count; $next++) {
                $candidate = trim($lines[$next]);
                if ($candidate === '' || str_starts_with($candidate, '#')) {
                    continue;
                }
                if ($bandwidth < $bestBandwidth) {
                    $bestBandwidth = $bandwidth;
                    $bestUrl = $candidate;
                }

                break;
            }
        }

        return $bestUrl;
    }

    private function decodePlaylist(string $body): string
    {
        if (str_contains($body, '#EXTM3U') || ! is_string($this->playlistKey) || $this->playlistKey === '') {
            return $body;
        }

        $trimmed = trim($body);
        $decoded = base64_decode($trimmed, true);
        if ($decoded === false || $decoded === '') {
            return $body;
        }

        if (str_contains($decoded, '#EXTM3U')) {
            return $decoded;
        }

        $key = base64_decode($this->playlistKey, true);
        if ($key === false || $key === '') {
            $key = $this->playlistKey;
        }

        if ($key === '') {
            return $body;
        }

        $xor = '';
        $keyLength = strlen($key);
        for ($i = 0, $length = strlen($decoded); $i < $length; $i++) {
            $xor .= $decoded[$i] ^ $key[$i % $keyLength];
        }

        return str_contains($xor, '#EXTM3U') ? $xor : $body;
    }

    private function unwrapPayload(string $body, mixed $offset, string $needle): string
    {
        if (! is_numeric($offset)) {
            return $body;
        }

        $offset = (int) $offset;
        if ($offset <= 0 || $offset >= strlen($body)) {
            return $body;
        }

        $unwrapped = substr($body, $offset);

        return str_contains($unwrapped, $needle) ? $unwrapped : $body;
    }

    private function resolveUrl(string $baseUrl, string $path): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $this->normalizeUrl($path);
        }

        if (str_starts_with($path, '//')) {
            $scheme = parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https';

            return $this->normalizeUrl($scheme.':'.$path);
        }

        $query = '';
        if (($pos = strpos($path, '?')) !== false) {
            $query = substr($path, $pos);
            $path = substr($path, 0, $pos);
        }
        if (str_starts_with($path, './')) {
            $path = substr($path, 2);
        }
        if (str_starts_with($path, '/')) {
            $parsed = parse_url($baseUrl);
            $origin = ($parsed['scheme'] ?? 'https').'://'.($parsed['host'] ?? '');

            return $this->normalizeUrl($origin.$path.$query);
        }

        return $this->normalizeUrl(rtrim($baseUrl, '/').'/'.ltrim($path, '/').$query);
    }

    private function normalizeSegmentUrl(string $url): string
    {
        $parsed = parse_url($url);
        if (! is_array($parsed) || empty($parsed['path'])) {
            return $url;
        }

        if (! preg_match('#(?:^|/)[^/]*(?:seg|segment|chunk|frag)[^/]*\.(?:jpe?g|html?|js|css|txt|png|webp|gif)$#i', $parsed['path'])) {
            return $url;
        }

        $parsed['path'] = (string) preg_replace('/\.[^.\/]+$/', '.ts', $parsed['path']);

        return $this->buildUrl($parsed);
    }

    private function normalizeUrl(string $url): string
    {
        $parsed = parse_url($url);
        if (! is_array($parsed) || empty($parsed['path'])) {
            return $url;
        }

        $segments = [];
        foreach (explode('/', (string) $parsed['path']) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($segments);

                continue;
            }
            $segments[] = $segment;
        }
        $parsed['path'] = '/'.implode('/', $segments);

        return $this->buildUrl($parsed);
    }

    private function buildUrl(array $parsed): string
    {
        $scheme = isset($parsed['scheme']) ? $parsed['scheme'].'://' : '';
        $host = (string) ($parsed['host'] ?? '');
        $port = isset($parsed['port']) ? ':'.$parsed['port'] : '';
        $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';
        $fragment = isset($parsed['fragment']) ? '#'.$parsed['fragment'] : '';

        return $scheme.$host.$port.($parsed['path'] ?? '').$query.$fragment;
    }

    private function isTsPayload(string $body): bool
    {
        return strlen($body) >= 188
            && ord($body[0]) === 0x47
            && ord($body[188]) === 0x47;
    }

    private function isValidUrl(string $url): bool
    {
        if (! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
            return false;
        }

        return (bool) filter_var($url, FILTER_VALIDATE_URL);
    }
}
