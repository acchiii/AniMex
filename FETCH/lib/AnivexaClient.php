<?php

/**
 * Anivexa backend client.
 *
 * Talks to the same Node service the Laravel admin uses:
 *   GET {base}/episodes/{provider}/{provider...}/{anilistId}?map=false
 *   GET {base}/{watch path}
 *
 * Only sub sources are considered.
 */
class AnivexaClient
{
    private const DEFAULT_PROVIDERS = [
        'anihq', 'reanime', 'anikoto', 'animegg', 'animenosub', 'anizone',
        'aniwaves', 'pahenime', 'kaa', 'animedunya', 'animeonsen', 'anipm',
    ];

    private const EPISODE_TIMEOUT = 60;

    private const WATCH_TIMEOUT = 45;

    private const WATCH_BATCH = 4;

    private const WATCH_RETRIES = 2;

    private const RETRY_BACKOFF_US = 2000000;

    private string $baseUrl;

    /** @var array<int,string> */
    private array $providers;

    private string $lastError = '';

    /** @var array<int,array<string,mixed>> */
    private array $indexCache = [];

    /** @var array<int,array<int,array<int,array<string,mixed>>>> */
    private array $candidateCache = [];

    public function __construct(string $baseUrl, array $providers = [])
    {
        $this->baseUrl = rtrim(trim($baseUrl), '/');

        $normalized = [];
        foreach ($providers as $provider) {
            $provider = strtolower(trim((string) $provider));
            if ($provider !== '') {
                $normalized[] = $provider;
            }
        }

        $this->providers = $normalized !== [] ? array_values(array_unique($normalized)) : self::DEFAULT_PROVIDERS;
    }

    public function isEnabled(): bool
    {
        return $this->baseUrl !== '';
    }

    public function lastError(): string
    {
        return $this->lastError;
    }

    /**
     * @return array<int,string>
     */
    public function providers(): array
    {
        return $this->providers;
    }

    /**
     * @return array<string,mixed>
     */
    public function fetchEpisodeList(int $anilistId): array
    {
        $index = $this->episodeIndex($anilistId);

        if (! empty($index['error'])) {
            return ['error' => $index['error']];
        }

        $expected = (int) ($index['mappings']['episodes'] ?? 0);
        $best = $this->bestEpisodeProvider($index['providers'], $expected);

        if ($best === null || empty($best['episodes'])) {
            return ['error' => 'Anivexa returned no episode lists'];
        }

        $seen = [];
        $episodes = [];

        foreach ($best['episodes'] as $episode) {
            $number = (int) ($episode['number'] ?? 0);

            if ($number <= 0 || isset($seen[$number])) {
                continue;
            }

            if (($episode['audio'] ?? 'sub') !== 'sub') {
                continue;
            }

            $seen[$number] = true;

            $episodes[] = [
                'number'      => $number,
                'title'       => self::episodeTitle($episode['title'] ?? null, $number),
                'image'       => $episode['image'] ?? null,
                'description' => $episode['description'] ?? null,
                'releaseDate' => $episode['releaseDate'] ?? null,
            ];
        }

        if ($episodes === []) {
            return ['error' => 'Anivexa returned no usable episodes'];
        }

        return [
            'episodes'      => $episodes,
            'provider'      => 'Anivexa/'.$best['provider'],
            'totalEpisodes' => count($episodes),
            'title'         => $index['mappings']['title'] ?? null,
        ];
    }

    /**
     * Map of episode number => up to 3 sub candidate paths.
     *
     * @return array<int,array<int,array<string,mixed>>>
     */
    public function episodeCandidates(int $anilistId): array
    {
        if (isset($this->candidateCache[$anilistId])) {
            return $this->candidateCache[$anilistId];
        }

        $index = $this->episodeIndex($anilistId);

        if (! empty($index['error'])) {
            return $this->candidateCache[$anilistId] = [];
        }

        $candidates = [];

        foreach ($index['providers'] as $provider) {
            foreach ($provider['episodes'] as $episode) {
                if (($episode['audio'] ?? 'sub') !== 'sub') {
                    continue;
                }

                $number = (int) ($episode['number'] ?? 0);
                if ($number <= 0) {
                    continue;
                }

                if (! isset($candidates[$number])) {
                    $candidates[$number] = [];
                }

                $paths = array_column($candidates[$number], 'path');
                if (in_array($episode['path'], $paths, true)) {
                    continue;
                }

                if (count($candidates[$number]) >= 3) {
                    continue;
                }

                $candidates[$number][] = [
                    'provider' => $provider['provider'],
                    'path'     => $episode['path'],
                    'audio'    => $episode['audio'],
                ];
            }
        }

        return $this->candidateCache[$anilistId] = $candidates;
    }

    /**
     * @param int[] $episodeNumbers
     * @return array<int,array<string,mixed>>
     */
    public function fetchSourcesBatch(int $anilistId, array $episodeNumbers): array
    {
        $this->lastError = '';

        $numbers = [];
        foreach ($episodeNumbers as $number) {
            $number = (int) $number;
            if ($number > 0) {
                $numbers[$number] = $number;
            }
        }
        $numbers = array_values($numbers);

        if ($numbers === []) {
            return [];
        }

        if (! $this->isEnabled()) {
            $results = [];
            foreach ($numbers as $number) {
                $results[$number] = [
                    'sources'   => [],
                    'subtitles' => [],
                    'error'     => 'Anivexa base URL is not configured',
                ];
            }

            return $results;
        }

        $candidateMap = $this->episodeCandidates($anilistId);
        $results = [];

        foreach (array_chunk($numbers, self::WATCH_BATCH) as $chunk) {
            $requests = [];
            $candidateLists = [];

            foreach ($chunk as $number) {
                $candidateLists[$number] = array_slice($candidateMap[$number] ?? [], 0, 3);

                foreach ($candidateLists[$number] as $index => $candidate) {
                    $requests[$number.':'.$index] = $this->watchUrl((string) $candidate['path']);
                }
            }

            $responses = [];

            if ($requests !== []) {
                $responses = Http::multiGet($requests, 3, self::WATCH_TIMEOUT, ['Accept: application/json']);

                for ($attempt = 1; $attempt <= self::WATCH_RETRIES; $attempt++) {
                    $retryRequests = [];

                    foreach ($requests as $key => $url) {
                        if ($this->shouldRetryWatchResponse($responses[$key] ?? null)) {
                            $retryRequests[$key] = $url;
                        }
                    }

                    if ($retryRequests === []) {
                        break;
                    }

                    usleep(self::RETRY_BACKOFF_US * $attempt);

                    $retryResponses = Http::multiGet($retryRequests, 3, self::WATCH_TIMEOUT, ['Accept: application/json']);

                    foreach ($retryResponses as $key => $response) {
                        $responses[$key] = $response;
                    }
                }
            }

            foreach ($chunk as $number) {
                $candidates = $candidateLists[$number] ?? [];

                if ($candidates === []) {
                    $results[$number] = [
                        'sources'   => [],
                        'subtitles' => [],
                        'error'     => "Anivexa has no episode {$number}",
                    ];

                    continue;
                }

                $sources = [];
                $subtitles = [];
                $providers = [];
                $errors = [];

                foreach ($candidates as $index => $candidate) {
                    $key = $number.':'.$index;
                    $provider = (string) $candidate['provider'];
                    $parsed = $this->parseWatchResponse($responses[$key] ?? null, $provider);

                    if (! empty($parsed['sources']) || ! empty($parsed['subtitles'])) {
                        $added = $this->mergeWatchResult($parsed, $sources, $subtitles);

                        if ($added > 0) {
                            $providers[] = $provider;

                            if (count($providers) >= 3) {
                                break;
                            }
                        }

                        continue;
                    }

                    $errors[] = $parsed['error'] ?? 'No sources';
                }

                if ($sources === [] && $subtitles === []) {
                    $results[$number] = [
                        'sources'   => [],
                        'subtitles' => [],
                        'error'     => 'Anivexa: no playable sources'.($errors !== [] ? ' ('.implode(' | ', array_slice($errors, 0, 3)).')' : ''),
                    ];

                    continue;
                }

                $results[$number] = [
                    'sources'   => $sources,
                    'subtitles' => $subtitles,
                    'provider'  => $providers !== [] ? 'Anivexa/'.implode('+', $providers) : 'Anivexa/subtitles',
                ];
            }

            usleep(1000000);
        }

        return $results;
    }

    /**
     * @return array<string,mixed>
     */
    private function episodeIndex(int $anilistId): array
    {
        if (isset($this->indexCache[$anilistId])) {
            return $this->indexCache[$anilistId];
        }

        $this->lastError = '';

        if (! $this->isEnabled()) {
            return $this->indexCache[$anilistId] = ['error' => 'Anivexa base URL is not configured'];
        }

        $chunks = array_chunk($this->providers, 3);
        $urls = [];

        foreach ($chunks as $index => $group) {
            $urls[$index] = $this->baseUrl.'/episodes/'.implode('/', $group).'/'.$anilistId.'?map=false';
        }

        $responses = Http::multiGet($urls, 3, self::EPISODE_TIMEOUT, ['Accept: application/json']);

        $retryUrls = [];

        foreach ($urls as $index => $url) {
            $response = $responses[$index] ?? null;

            if (! is_array($response) || ! $response['ok'] || ! is_array($response['json'])) {
                $retryUrls[$index] = $url;
            }
        }

        if ($retryUrls !== []) {
            usleep(self::RETRY_BACKOFF_US);

            $retryResponses = Http::multiGet($retryUrls, 3, self::EPISODE_TIMEOUT, ['Accept: application/json']);

            foreach ($retryResponses as $index => $response) {
                $responses[$index] = $response;
            }
        }

        $result = ['mappings' => [], 'providers' => []];
        $errors = [];

        foreach ($chunks as $index => $group) {
            $response = $responses[(string) $index] ?? null;

            if (! is_array($response) || ! $response['ok'] || ! is_array($response['json'])) {
                $status = is_array($response) ? (int) ($response['status'] ?? 0) : 0;
                $errors[] = 'episodes request failed'.($status > 0 ? ' (HTTP '.$status.')' : '');

                continue;
            }

            $data = $response['json'];
            $mappings = $data['mappings'] ?? [];

            if ($result['mappings'] === [] && is_array($mappings)) {
                $result['mappings'] = $mappings;
            }

            foreach ($group as $provider) {
                $block = $data[$provider] ?? null;

                if (! is_array($block) || isset($block['error'])) {
                    $errors[] = $provider.': '.(is_array($block) ? (string) ($block['error'] ?? 'unavailable') : 'unavailable');

                    continue;
                }

                $lists = $block['episodes'] ?? null;
                if (! is_array($lists)) {
                    $errors[] = $provider.': invalid episodes payload';

                    continue;
                }

                $episodes = [];
                $seen = [];

                foreach (['sub', 'dub'] as $audio) {
                    $list = $lists[$audio] ?? null;
                    if (! is_array($list)) {
                        continue;
                    }

                    foreach ($list as $episode) {
                        if (! is_array($episode)) {
                            continue;
                        }

                        $number = $this->episodeNumber($episode['number'] ?? null);
                        if ($number <= 0 || isset($seen[$number])) {
                            continue;
                        }

                        $seen[$number] = true;
                        $path = (string) ($episode['id'] ?? "watch/{$provider}/{$anilistId}/{$audio}/{$provider}-{$number}");

                        $episodes[] = [
                            'number'      => $number,
                            'audio'       => $audio,
                            'path'        => ltrim($path, '/'),
                            'title'       => $episode['title'] ?? null,
                            'image'       => $episode['image'] ?? null,
                            'description' => $episode['description'] ?? null,
                            'releaseDate' => $episode['airDate'] ?? null,
                        ];
                    }
                }

                if ($episodes === []) {
                    $errors[] = $provider.': no episodes';

                    continue;
                }

                $result['providers'][] = [
                    'provider' => $provider,
                    'meta'     => is_array($block['meta'] ?? null) ? $block['meta'] : [],
                    'episodes' => $episodes,
                ];
            }
        }

        if ($result['providers'] === []) {
            $mappingError = is_array($result['mappings']) ? ($result['mappings']['error'] ?? null) : null;
            $this->lastError = (string) ($mappingError ?: implode(' | ', array_slice($errors, 0, 6)) ?: 'Anivexa returned no episode lists');

            return $this->indexCache[$anilistId] = ['error' => $this->lastError];
        }

        return $this->indexCache[$anilistId] = $result;
    }

    /**
     * @param array<int,array<string,mixed>> $providers
     * @return array<string,mixed>|null
     */
    private function bestEpisodeProvider(array $providers, int $expected): ?array
    {
        $best = null;
        $bestScore = -1;

        foreach ($providers as $provider) {
            $score = $this->providerScore($provider, $expected);

            if ($score > $bestScore) {
                $best = $provider;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @param array<string,mixed> $provider
     */
    private function providerScore(array $provider, int $expected): int
    {
        $subNumbers = [];
        $hasDub = false;

        foreach ($provider['episodes'] ?? [] as $episode) {
            if (($episode['audio'] ?? 'sub') === 'dub') {
                $hasDub = true;

                continue;
            }

            $number = (int) ($episode['number'] ?? 0);
            if ($number > 0) {
                $subNumbers[$number] = $number;
            }
        }

        $numbers = array_values($subNumbers);
        sort($numbers, SORT_NUMERIC);

        $count = count($numbers);
        $contiguous = 0;
        $next = 1;

        foreach ($numbers as $number) {
            if ($number === $next) {
                $contiguous++;
                $next++;
            }
        }

        $coverage = $expected > 0 ? min($count, $expected) / $expected : 0;
        $match = (float) (($provider['meta']['matchScore'] ?? 0));

        return ($contiguous * 1000)
            + ($count * 100)
            + (int) ($coverage * 500)
            + (int) ($match * 1000)
            + ($hasDub ? 50 : 0);
    }

    private function shouldRetryWatchResponse($response): bool
    {
        if (! is_array($response)) {
            return true;
        }

        $status = (int) ($response['status'] ?? 0);

        if ($status >= 400 && $status < 500 && ! in_array($status, [408, 425, 429], true)) {
            return false;
        }

        return empty($response['ok']) || ! is_array($response['json'] ?? null);
    }

    /**
     * @param array<string,mixed>|null $response
     * @return array<string,mixed>
     */
    private function parseWatchResponse(?array $response, string $provider): array
    {
        if (! is_array($response) || ! $response['ok']) {
            $status = is_array($response) ? (int) ($response['status'] ?? 0) : 0;
            $error = is_array($response) && ! empty($response['error']) ? ': '.$response['error'] : '';

            return [
                'sources'   => [],
                'subtitles' => [],
                'error'     => 'HTTP '.$status.$error,
            ];
        }

        if (! is_array($response['json'])) {
            return ['sources' => [], 'subtitles' => [], 'error' => 'Invalid JSON'];
        }

        return $this->normalizeWatch($response['json'], $provider);
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function normalizeWatch(array $data, string $provider): array
    {
        $headers = isset($data['headers']) && is_array($data['headers']) ? $data['headers'] : [];

        $streams = $data['streams'] ?? null;
        if (! is_array($streams) || $streams === []) {
            $streams = $data['sources'] ?? [];
        }
        if (! is_array($streams)) {
            $streams = [];
        }

        $rootUrl = (string) ($data['proxiedUrl'] ?? $data['stream_url'] ?? '');

        if ($rootUrl !== '') {
            $rootExists = false;

            foreach ($streams as $stream) {
                if (! is_array($stream)) {
                    continue;
                }

                $streamUrl = (string) ($stream['proxiedUrl'] ?? $stream['extractedUrl'] ?? $stream['url'] ?? '');

                if ($streamUrl === $rootUrl) {
                    $rootExists = true;

                    break;
                }
            }

            if (! $rootExists) {
                array_unshift($streams, [
                    'url'       => $rootUrl,
                    'type'      => 'hls',
                    'server'    => $data['server'] ?? $provider,
                    'headers'   => $headers,
                    'subtitles' => $data['subtitles'] ?? [],
                ]);
            }
        }

        $sources = [];
        $seenSources = [];
        $subtitles = [];
        $seenSubtitles = [];

        $providerReferers = [
            'reanime'  => 'https://flixcloud.cc/',
            'pahenime' => 'https://pahe.in/',
            'anikoto'  => 'https://anikoto.to/',
        ];

        foreach ($streams as $stream) {
            if (! is_array($stream)) {
                continue;
            }

            if (array_key_exists('isActive', $stream) && ! $stream['isActive']) {
                continue;
            }

            $rawType = strtolower((string) ($stream['extractedType'] ?? $stream['type'] ?? ''));
            $url = (string) ($stream['proxiedUrl'] ?? $stream['extractedUrl'] ?? $stream['url'] ?? '');

            if ($this->hasClientIpToken($url)) {
                continue;
            }

            if ($rawType === 'dash' || preg_match('/\.mpd(?:[?#]|$)/i', $url)) {
                $embedUrl = (string) ($stream['embed'] ?? $stream['embedUrl'] ?? '');

                if ($embedUrl === '') {
                    continue;
                }

                $url = $embedUrl;
                $rawType = 'embed';
            }

            $isHls = $rawType === 'hls'
                || preg_match('/\.m3u8(?:[?#]|$)/i', $url)
                || str_contains($url, 'master.txt');
            $isMp4 = $rawType === 'mp4' || preg_match('/\.mp4(?:[?#]|$)/i', $url);
            $isEmbed = in_array($rawType, ['embed', 'iframe', 'web'], true)
                || str_starts_with($rawType, 'iframe')
                || (! $isHls && ! $isMp4 && str_starts_with($url, 'http'));

            if ($url === '' || (! $isHls && ! $isMp4 && ! $isEmbed)) {
                continue;
            }

            $type = $isEmbed ? 'embed' : ($isHls ? 'hls' : 'mp4');

            if (isset($seenSources[$url])) {
                continue;
            }
            $seenSources[$url] = true;

            $streamHeaders = $headers;
            $extraHeaders = $stream['headers'] ?? null;

            if (is_array($extraHeaders)) {
                $streamHeaders = array_merge($streamHeaders, $extraHeaders);
            }

            $referer = $stream['referer']
                ?? $data['referer']
                ?? ($providerReferers[$provider] ?? null);

            $hasReferer = false;
            foreach ($streamHeaders as $headerKey => $headerValue) {
                if (strtolower((string) $headerKey) === 'referer') {
                    $hasReferer = true;

                    break;
                }
            }

            if ($referer && ! $hasReferer) {
                $streamHeaders['Referer'] = (string) $referer;
            }

            $quality = $this->quality((string) ($stream['quality'] ?? ''));
            $label = (string) ($stream['server'] ?? $stream['name'] ?? $provider);

            $playlistKey = $stream['playlist_key']
                ?? $stream['playlistKey']
                ?? $stream['key']
                ?? $data['playlist_key']
                ?? $data['playlistKey']
                ?? $data['key']
                ?? null;

            $wrappedFormat = $stream['wrappedFormat'] ?? $data['wrappedFormat'] ?? null;
            $wrapperOffsets = $stream['wrapperOffsets'] ?? $data['wrapperOffsets'] ?? null;

            $metadata = [
                'provider'        => $provider,
                'server'          => (string) ($stream['server'] ?? $data['server'] ?? ''),
                'referer'         => (string) ($referer ?: ''),
                'format'          => $type,
                'playlist_key'    => $playlistKey,
                'wrapped_format'  => $wrappedFormat,
                'wrapper_offsets' => is_array($wrapperOffsets) ? $wrapperOffsets : null,
                'fetched_at'      => time(),
            ];

            $metadata = array_filter($metadata, function ($value) {
                return $value !== null && $value !== '';
            });

            $sources[] = [
                'label'           => $label !== '' ? $label : $provider,
                'quality'         => $quality,
                'url'             => $url,
                'type'            => $type,
                'language'        => 'sub',
                'is_active'       => true,
                'video_server_id' => null,
                'headers'         => $streamHeaders,
                'provider'        => $provider,
                'metadata'        => $metadata,
            ];

            foreach ((array) ($stream['subtitles'] ?? []) as $subtitle) {
                $this->addSubtitle($subtitles, $seenSubtitles, $subtitle);
            }
        }

        foreach ((array) ($data['subtitles'] ?? []) as $subtitle) {
            $this->addSubtitle($subtitles, $seenSubtitles, $subtitle);
        }

        return ['sources' => $sources, 'subtitles' => $subtitles];
    }

    /**
     * @param array<int,array<string,mixed>> $subtitles
     * @param array<string,bool>             $seen
     */
    private function addSubtitle(array &$subtitles, array &$seen, $subtitle): void
    {
        if (! is_array($subtitle)) {
            return;
        }

        $url = (string) ($subtitle['url'] ?? $subtitle['file'] ?? '');

        if ($url === '' || isset($seen[$url])) {
            return;
        }

        $lang = strtolower((string) ($subtitle['srclang'] ?? $subtitle['lang'] ?? ''));
        $labelText = strtolower((string) ($subtitle['label'] ?? ''));

        if (str_contains($labelText, 'japanese') || str_contains($labelText, '日本語')) {
            $language = 'ja';
            $label = '日本語';
        } elseif (str_contains($labelText, 'english')) {
            $language = 'en';
            $label = 'English';
        } elseif ($labelText === '' && (str_starts_with($lang, 'ja') || str_starts_with($lang, 'jp'))) {
            $language = 'ja';
            $label = '日本語';
        } elseif ($labelText === '' && str_starts_with($lang, 'en')) {
            $language = 'en';
            $label = 'English';
        } else {
            return;
        }

        $seen[$url] = true;

        $subtitles[] = [
            'language'   => $language,
            'label'      => (string) ($subtitle['label'] ?? $label),
            'file_path'  => $url,
            'is_default' => (bool) ($subtitle['default'] ?? ($language === 'en')),
        ];
    }

    /**
     * @param array<string,mixed>            $result
     * @param array<int,array<string,mixed>> $sources
     * @param array<int,array<string,mixed>> $subtitles
     */
    private function mergeWatchResult(array $result, array &$sources, array &$subtitles): int
    {
        $seenSources = [];
        foreach ($sources as $source) {
            $url = (string) ($source['url'] ?? '');
            if ($url !== '') {
                $seenSources[$url] = true;
            }
        }

        $seenSubtitles = [];
        foreach ($subtitles as $subtitle) {
            $url = (string) ($subtitle['file_path'] ?? '');
            if ($url !== '') {
                $seenSubtitles[$url] = true;
            }
        }

        $added = 0;

        foreach ((array) ($result['sources'] ?? []) as $source) {
            if (! is_array($source)) {
                continue;
            }

            $url = (string) ($source['url'] ?? '');

            if ($url === '' || isset($seenSources[$url])) {
                continue;
            }

            $seenSources[$url] = true;
            $sources[] = $source;
            $added++;
        }

        foreach ((array) ($result['subtitles'] ?? []) as $subtitle) {
            if (! is_array($subtitle)) {
                continue;
            }

            $url = (string) ($subtitle['file_path'] ?? '');

            if ($url === '' || isset($seenSubtitles[$url])) {
                continue;
            }

            $seenSubtitles[$url] = true;
            $subtitles[] = $subtitle;
        }

        return $added;
    }

    private function hasClientIpToken(string $url): bool
    {
        $query = (string) parse_url($url, PHP_URL_QUERY);

        if ($query === '') {
            return false;
        }

        parse_str($query, $params);

        $token = $params['token'] ?? null;
        if (! is_string($token) || substr_count($token, '.') !== 2) {
            return false;
        }

        $parts = explode('.', $token);
        $payload = strtr($parts[1], '-_', '+/');
        $remainder = strlen($payload) % 4;

        if ($remainder > 0) {
            $payload = str_pad($payload, strlen($payload) + (4 - $remainder), '=');
        }

        $decoded = base64_decode($payload, true);

        if ($decoded === false) {
            return false;
        }

        $claims = json_decode($decoded, true);

        return is_array($claims) && isset($claims['client_ip']);
    }

    private function quality(string $quality): string
    {
        $quality = strtolower(trim($quality));

        if (is_numeric($quality)) {
            $quality .= 'p';
        }

        if ($quality === '4k') {
            return '4K';
        }

        return in_array($quality, ['360p', '480p', '720p', '1080p'], true) ? $quality : '720p';
    }

    private function episodeNumber($value): int
    {
        if (! is_numeric($value)) {
            return 0;
        }

        $number = (float) $value;

        if (abs($number - round($number)) > 0.001) {
            return 0;
        }

        return max(0, (int) round($number));
    }

    private function watchUrl(string $path): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return $this->baseUrl.'/'.ltrim($path, '/');
    }

    private static function episodeTitle(?string $title, int $number): string
    {
        $value = html_entity_decode(strip_tags((string) $title), ENT_QUOTES, 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', $value);
        $value = trim((string) $value);

        if ($value === '') {
            return 'Episode '.$number;
        }

        $pattern = '/^(?:ep(?:isode)?\.?\s*#?\d+|第\s*\d+\s*[話话])\s*(?:[-:.\x{2013}\x{2014}]\s*)?/iu';

        for ($i = 0; $i < 2; $i++) {
            $next = preg_replace($pattern, '', $value);
            $next = $next === null ? $value : $next;

            if ($next === $value) {
                break;
            }

            $value = $next;
        }

        $value = preg_replace('/^[\s\-:.\x{2013}\x{2014}]+/u', '', $value);
        $value = trim((string) $value);

        return $value !== '' ? $value : 'Episode '.$number;
    }
}
