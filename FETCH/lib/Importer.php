<?php

/**
 * Orchestrates the popular-anime import, writing straight to PostgreSQL.
 *
 * Behaviour mirrors the Laravel admin import:
 *  - skip anime that already exist unless --repair is used
 *  - one sub video source per episode (720p preferred, otherwise first)
 *  - store English/Japanese subtitles when available
 *  - --repair adds missing episodes, video sources, and subtitles
 */
class Importer
{
    private PDO $pdo;

    private AniListClient $anilist;

    private AnivexaClient $anivexa;

    /** @var array<string,mixed> */
    private array $options;

    /** @var array<string,int> */
    private array $stats = [
        'anime_imported'            => 0,
        'anime_repaired'            => 0,
        'anime_planned'             => 0,
        'anime_skipped'             => 0,
        'failed_anime'              => 0,
        'episodes_created'          => 0,
        'sources'                   => 0,
        'subtitles'                 => 0,
        'episodes_without_sources'  => 0,
        'episodes_without_subtitles' => 0,
    ];

    public function __construct(PDO $pdo, AniListClient $anilist, AnivexaClient $anivexa, array $options)
    {
        $this->pdo = $pdo;
        $this->anilist = $anilist;
        $this->anivexa = $anivexa;
        $this->options = $options;
    }

    public function run(): int
    {
        $limit = max(1, (int) ($this->options['limit'] ?? 10));
        $page = max(1, (int) ($this->options['page'] ?? 1));
        $malId = (int) ($this->options['mal_id'] ?? 0);

        if ($malId > 0) {
            Log::info("Single-anime mode: mal_id={$malId}");
            $popular = [[
                'mal_id'     => $malId,
                'anilist_id' => 0,
                'title'      => 'MAL '.$malId,
            ]];
        } else {
            Log::info("Fetching top {$limit} popular anime from AniList (page {$page})...");
            $popular = $this->fetchPopular($limit, $page);
        }

        if ($popular === []) {
            Log::error('AniList returned no popular anime'.($this->anilist->lastError() !== '' ? ': '.$this->anilist->lastError() : ''));

            return 1;
        }

        foreach ($popular as $media) {
            $mal = (int) ($media['mal_id'] ?? 0);
            $anilist = (int) ($media['anilist_id'] ?? 0);
            $title = (string) ($media['title'] ?? ('MAL '.$mal));

            Log::info(str_repeat('-', 60));
            Log::info("Anime: {$title} (mal={$mal}, anilist={$anilist})");

            $existingId = $this->findExistingAnime($mal, $anilist);
            $repair = ! empty($this->options['repair']);
            $dryRun = ! empty($this->options['dry_run']);

            if ($existingId !== null && ! $repair) {
                Log::info('  exists, skipping');
                $this->stats['anime_skipped']++;
            } elseif ($existingId !== null) {
                if ($dryRun) {
                    $this->planRepair($existingId);
                } else {
                    try {
                        $this->repairAnime($existingId, $media);
                    } catch (Throwable $e) {
                        Log::error('  repair failed: '.$e->getMessage());
                        $this->stats['failed_anime']++;
                    }
                }
            } elseif ($dryRun) {
                $this->planAnime($media);
            } else {
                try {
                    $this->importAnime($media);
                } catch (Throwable $e) {
                    Log::error('  import failed: '.$e->getMessage());
                    $this->stats['failed_anime']++;
                }
            }

            $sleep = (float) ($this->options['sleep'] ?? 0);
            if ($sleep > 0) {
                usleep((int) round($sleep * 1000000));
            }
        }

        if (! empty($this->options['flush_cache']) && empty($this->options['dry_run'])) {
            $this->flushCache();
        }

        $this->printSummary();

        return ($this->stats['failed_anime'] > 0 && $this->stats['anime_imported'] === 0) ? 1 : 0;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function fetchPopular(int $limit, int $startPage): array
    {
        $perPage = max(1, min(50, $limit));
        $page = $startPage;
        $media = [];

        while (count($media) < $limit && $page < $startPage + 20) {
            $batch = $this->anilist->popular($page, $perPage);

            if ($batch === []) {
                break;
            }

            foreach ($batch as $item) {
                $media[] = $item;

                if (count($media) >= $limit) {
                    break;
                }
            }

            $page++;
        }

        return array_slice($media, 0, $limit);
    }

    /**
     * @param array<string,mixed> $media
     */
    private function planAnime(array $media): void
    {
        $malId = (int) ($media['mal_id'] ?? 0);
        $mediaAnilistId = (int) ($media['anilist_id'] ?? 0);

        $full = $this->anilist->getByMalId($malId);

        if (! is_array($full)) {
            Log::warn('  [dry-run] metadata fetch failed: '.$this->anilist->lastError());

            return;
        }

        $parsed = $this->anilist->parseAnimeData($full, $malId);
        $anilistId = (int) ($parsed['anilist_id'] ?? 0) ?: $mediaAnilistId;

        Log::info(
            '  [dry-run] would create slug='.$parsed['slug']
            .', type='.$parsed['type']
            .', status='.$parsed['status']
            .', episodes_count='.($parsed['episodes_count'] !== null ? $parsed['episodes_count'] : '?')
        );

        if ($anilistId > 0) {
            $list = $this->anivexa->fetchEpisodeList($anilistId);

            if (empty($list['error'])) {
                Log::info('  [dry-run] Anivexa episodes: '.count($list['episodes']).' via '.($list['provider'] ?? '?'));
            } else {
                Log::warn('  [dry-run] Anivexa episode list failed: '.$list['error']);
            }
        }

        $this->stats['anime_planned']++;
    }

    private function planRepair(int $animeId): void
    {
        $missingVideo = $this->episodesWithoutSubSource($animeId);
        $missingSubtitles = $this->episodesWithoutSubtitle($animeId);

        if ($missingVideo === [] && $missingSubtitles === []) {
            Log::info('  [dry-run] nothing to repair for existing anime #'.$animeId);

            return;
        }

        Log::info(
            '  [dry-run] would repair existing anime #'.$animeId
            .': '.count($missingVideo).' missing video source(s), '
            .count($missingSubtitles).' missing subtitle(s)'
        );

        $this->stats['anime_repaired']++;
    }

    /**
     * @param array<string,mixed> $media
     */
    private function importAnime(array $media): void
    {
        $malId = (int) ($media['mal_id'] ?? 0);
        $mediaAnilistId = (int) ($media['anilist_id'] ?? 0);

        $full = $this->anilist->getByMalId($malId);

        if (! is_array($full)) {
            throw new RuntimeException('AniList metadata fetch failed: '.$this->anilist->lastError());
        }

        $parsed = $this->anilist->parseAnimeData($full, $malId);
        $anilistId = (int) ($parsed['anilist_id'] ?? 0) ?: $mediaAnilistId;

        if ($this->findExistingAnime((int) $parsed['mal_id'], $anilistId) !== null) {
            Log::info('  exists, skipping');
            $this->stats['anime_skipped']++;

            return;
        }

        $animeId = $this->createAnime($parsed);

        if ($animeId === null) {
            throw new RuntimeException('Failed to insert anime row');
        }

        Log::info("  created anime #{$animeId} slug={$parsed['slug']}");

        $episodes = [];

        if ($anilistId > 0) {
            $list = $this->anivexa->fetchEpisodeList($anilistId);

            if (empty($list['error']) && ! empty($list['episodes'])) {
                foreach ($list['episodes'] as $episode) {
                    $episodes[] = [
                        'number'    => (int) $episode['number'],
                        'title'     => $episode['title'] ?? null,
                        'synopsis'  => $episode['description'] ?? null,
                        'thumbnail' => $episode['image'] ?? null,
                        'aired_at'  => $episode['releaseDate'] ?? null,
                    ];
                }

                Log::info('  episode list: '.count($episodes).' via '.($list['provider'] ?? 'Anivexa'));
            } else {
                Log::warn('  Anivexa episode list failed: '.($list['error'] ?? 'unknown error'));
            }
        }

        if ($episodes === []) {
            $count = (int) ($parsed['episodes_count'] ?? 0);

            if ($count > 0) {
                $count = min(1000, $count);

                for ($number = 1; $number <= $count; $number++) {
                    $episodes[] = [
                        'number' => $number,
                        'title'  => 'Episode '.$number,
                    ];
                }

                Log::info('  using '.count($episodes).' placeholder episodes from metadata');
            }
        }

        $created = $this->insertMissingEpisodes($animeId, $episodes);
        $this->stats['episodes_created'] += $created;
        Log::info("  episodes inserted: {$created}");

        if ($anilistId > 0) {
            $this->importSourcesForAnime($animeId, $anilistId);
        } else {
            Log::warn('  no AniList id available; skipped source import');
        }

        $this->stats['anime_imported']++;
    }

    /**
     * @param array<string,mixed> $media
     */
    private function repairAnime(int $animeId, array $media): void
    {
        $row = $this->loadAnimeForRepair($animeId);

        if ($row === null) {
            throw new RuntimeException('existing anime row not found');
        }

        Log::info("  repairing existing anime #{$animeId}");

        $mediaMalId = (int) ($media['mal_id'] ?? 0);
        $mediaAnilistId = (int) ($media['anilist_id'] ?? 0);
        $anilistId = (int) ($row['anilist_id'] ?? 0);

        if ($anilistId <= 0 && $mediaAnilistId > 0) {
            $anilistId = $mediaAnilistId;
        }

        if ($anilistId <= 0) {
            $malId = (int) ($row['mal_id'] ?? 0) ?: $mediaMalId;

            if ($malId > 0) {
                $full = $this->anilist->getByMalId($malId);

                if (is_array($full)) {
                    $parsed = $this->anilist->parseAnimeData($full, $malId);
                    $anilistId = (int) ($parsed['anilist_id'] ?? 0);
                }
            }
        }

        if ($anilistId <= 0) {
            Log::warn('  repair skipped: no AniList id available');

            return;
        }

        $list = $this->anivexa->fetchEpisodeList($anilistId);
        $episodes = [];

        if (empty($list['error']) && ! empty($list['episodes'])) {
            foreach ($list['episodes'] as $episode) {
                $episodes[] = [
                    'number'    => (int) $episode['number'],
                    'title'     => $episode['title'] ?? null,
                    'synopsis'  => $episode['description'] ?? null,
                    'thumbnail' => $episode['image'] ?? null,
                    'aired_at'  => $episode['releaseDate'] ?? null,
                ];
            }

            Log::info('  episode list: '.count($episodes).' via '.($list['provider'] ?? 'Anivexa'));

            $created = $this->insertMissingEpisodes($animeId, $episodes);
            $this->stats['episodes_created'] += $created;
            Log::info("  episodes inserted: {$created}");
        } else {
            Log::warn('  episode list refresh failed: '.($list['error'] ?? 'unknown error'));
        }

        $this->importSourcesForAnime($animeId, $anilistId);

        $this->stats['anime_repaired']++;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function loadAnimeForRepair(int $animeId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, mal_id, anilist_id FROM anime WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $animeId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    private function findExistingAnime(int $malId, int $anilistId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM anime WHERE mal_id = :mal OR anilist_id = :anilist LIMIT 1');
        $stmt->execute([
            ':mal'     => $malId > 0 ? $malId : -1,
            ':anilist' => $anilistId > 0 ? $anilistId : -1,
        ]);

        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /**
     * @param array<string,mixed> $parsed
     */
    private function createAnime(array $parsed): ?int
    {
        $studioId = null;

        if (! empty($parsed['studios'][0]['name'])) {
            $studioId = $this->firstOrCreateBySlug('studios', (string) $parsed['studios'][0]['name']);
        }

        $malId = (int) ($parsed['mal_id'] ?? 0);
        $anilistId = (int) ($parsed['anilist_id'] ?? 0);

        $baseSlug = (string) ($parsed['slug'] ?? '');
        if ($baseSlug === '') {
            $baseSlug = 'anime-'.$malId;
        }

        $slug = $baseSlug;

        $check = $this->pdo->prepare('SELECT 1 FROM anime WHERE slug = :slug LIMIT 1');
        $check->execute([':slug' => $slug]);

        if ($check->fetchColumn() !== false) {
            $slug = $baseSlug.'-'.$malId;
        }

        $sql = 'INSERT INTO anime (
                    mal_id, anilist_id, title, title_english, title_japanese, slug, synopsis,
                    cover_image, banner_image, trailer_url, type, status, season, year,
                    aired_from, aired_to, episodes_count, episode_duration, rating, source,
                    studio_id, score, score_count, popularity, rank, favorites_count,
                    created_at, updated_at
                ) VALUES (
                    :mal_id, :anilist_id, :title, :title_english, :title_japanese, :slug, :synopsis,
                    :cover_image, :banner_image, :trailer_url, :type, :status, :season, :year,
                    :aired_from, :aired_to, :episodes_count, :episode_duration, :rating, :source,
                    :studio_id, :score, :score_count, :popularity, :rank, :favorites_count,
                    :created_at, :updated_at
                ) RETURNING id';

        $now = $this->now();
        $attempt = 0;

        while (true) {
            $stmt = $this->pdo->prepare($sql);

            try {
                $stmt->execute([
                    ':mal_id'           => $malId > 0 ? $malId : null,
                    ':anilist_id'       => $anilistId > 0 ? $anilistId : null,
                    ':title'            => (string) $parsed['title'],
                    ':title_english'    => $parsed['title_english'] ?? null,
                    ':title_japanese'   => $parsed['title_japanese'] ?? null,
                    ':slug'             => $slug,
                    ':synopsis'         => $parsed['synopsis'] ?? null,
                    ':cover_image'      => $parsed['cover_image'] ?? null,
                    ':banner_image'     => $parsed['banner_image'] ?? null,
                    ':trailer_url'      => $parsed['trailer_url'] ?? null,
                    ':type'             => (string) $parsed['type'],
                    ':status'           => (string) $parsed['status'],
                    ':season'           => $parsed['season'] ?? null,
                    ':year'             => $parsed['year'] !== null ? (int) $parsed['year'] : null,
                    ':aired_from'       => $parsed['aired_from'] ?? null,
                    ':aired_to'         => $parsed['aired_to'] ?? null,
                    ':episodes_count'   => $parsed['episodes_count'] !== null ? (int) $parsed['episodes_count'] : null,
                    ':episode_duration' => $parsed['episode_duration'] !== null ? (int) $parsed['episode_duration'] : null,
                    ':rating'           => (string) $parsed['rating'],
                    ':source'           => $parsed['source'] ?? null,
                    ':studio_id'        => $studioId,
                    ':score'            => (float) ($parsed['score'] ?? 0),
                    ':score_count'      => (int) ($parsed['score_count'] ?? 0),
                    ':popularity'       => (int) ($parsed['popularity'] ?? 0),
                    ':rank'             => $parsed['rank'] ?? null,
                    ':favorites_count'  => (int) ($parsed['favorites_count'] ?? 0),
                    ':created_at'       => $now,
                    ':updated_at'       => $now,
                ]);

                $id = $stmt->fetchColumn();

                if ($id === false) {
                    return null;
                }

                $animeId = (int) $id;
                $this->syncGenres($animeId, is_array($parsed['genres'] ?? null) ? $parsed['genres'] : []);

                return $animeId;
            } catch (PDOException $e) {
                $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());

                if ($sqlState === '23505' && $attempt < 10) {
                    $attempt++;
                    $slug = $baseSlug.'-'.$malId.($attempt > 1 ? '-'.$attempt : '');

                    continue;
                }

                throw $e;
            }
        }
    }

    private function firstOrCreateBySlug(string $table, string $name): ?int
    {
        $name = trim($name);

        if ($name === '') {
            return null;
        }

        $slug = $this->slugify($name);

        if ($slug === '') {
            return null;
        }

        $now = $this->now();

        $sql = "INSERT INTO {$table} (name, slug, created_at, updated_at)
                VALUES (:name, :slug, :created_at, :updated_at)
                ON CONFLICT (slug) DO UPDATE
                    SET name = EXCLUDED.name, updated_at = EXCLUDED.updated_at
                RETURNING id";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':name'       => $name,
            ':slug'       => $slug,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /**
     * @param array<int,array<string,mixed>> $genres
     */
    private function syncGenres(int $animeId, array $genres): void
    {
        $genreIds = [];

        foreach ($genres as $genre) {
            $name = (string) ($genre['name'] ?? '');
            $genreId = $this->firstOrCreateBySlug('genres', $name);

            if ($genreId !== null) {
                $genreIds[$genreId] = $genreId;
            }
        }

        if ($genreIds === []) {
            return;
        }

        $stmt = $this->pdo->prepare('INSERT INTO anime_genre (anime_id, genre_id) VALUES (:anime_id, :genre_id) ON CONFLICT DO NOTHING');

        foreach ($genreIds as $genreId) {
            $stmt->execute([':anime_id' => $animeId, ':genre_id' => $genreId]);
        }
    }

    /**
     * @param array<int,array<string,mixed>> $episodes
     */
    private function insertMissingEpisodes(int $animeId, array $episodes): int
    {
        if ($episodes === []) {
            return 0;
        }

        $sql = 'INSERT INTO episodes (anime_id, number, title, synopsis, thumbnail, aired_at, created_at, updated_at)
                VALUES (:anime_id, :number, :title, :synopsis, :thumbnail, :aired_at, :created_at, :updated_at)
                ON CONFLICT (anime_id, number) DO NOTHING';

        $stmt = $this->pdo->prepare($sql);
        $now = $this->now();
        $created = 0;

        foreach ($episodes as $episode) {
            $number = (int) ($episode['number'] ?? 0);

            if ($number <= 0) {
                continue;
            }

            $airedAt = $episode['aired_at'] ?? null;
            if ($airedAt !== null && $airedAt !== '') {
                $airedAt = substr((string) $airedAt, 0, 10);
            } else {
                $airedAt = null;
            }

            $stmt->execute([
                ':anime_id'   => $animeId,
                ':number'     => $number,
                ':title'      => $episode['title'] ?? null,
                ':synopsis'   => $episode['synopsis'] ?? null,
                ':thumbnail'  => $episode['thumbnail'] ?? null,
                ':aired_at'   => $airedAt,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);

            $created += $stmt->rowCount();
        }

        return $created;
    }

    private function importSourcesForAnime(int $animeId, int $anilistId): void
    {
        $targets = [];

        foreach ($this->episodesWithoutSubSource($animeId) as $episode) {
            $number = (int) $episode['number'];

            if ($number <= 0) {
                continue;
            }

            if (! isset($targets[$number])) {
                $targets[$number] = [
                    'id'       => (int) $episode['id'],
                    'video'    => false,
                    'subtitle' => false,
                ];
            }

            $targets[$number]['video'] = true;
        }

        foreach ($this->episodesWithoutSubtitle($animeId) as $episode) {
            $number = (int) $episode['number'];

            if ($number <= 0) {
                continue;
            }

            if (! isset($targets[$number])) {
                $targets[$number] = [
                    'id'       => (int) $episode['id'],
                    'video'    => false,
                    'subtitle' => false,
                ];
            }

            $targets[$number]['subtitle'] = true;
        }

        if ($targets === []) {
            Log::info('  all episodes already have a video source and subtitles');

            return;
        }

        ksort($targets, SORT_NUMERIC);

        $maxEpisodes = (int) ($this->options['max_episodes'] ?? 0);
        if ($maxEpisodes > 0) {
            $targets = array_slice($targets, 0, $maxEpisodes, true);
        }

        $videoTargets = 0;
        $subtitleTargets = 0;

        foreach ($targets as $target) {
            if ($target['video']) {
                $videoTargets++;
            }

            if ($target['subtitle']) {
                $subtitleTargets++;
            }
        }

        Log::info(
            '  fetching sources for '.count($targets).' episode(s)'
            ." ({$videoTargets} missing video, {$subtitleTargets} missing subtitles)..."
        );

        $importedSources = 0;
        $importedSubtitles = 0;
        $stillMissingVideo = 0;
        $stillMissingSubtitles = 0;

        foreach (array_chunk(array_keys($targets), 8) as $chunk) {
            $results = $this->anivexa->fetchSourcesBatch($anilistId, $chunk);

            foreach ($chunk as $number) {
                $target = $targets[$number] ?? null;

                if ($target === null) {
                    continue;
                }

                $result = $results[$number] ?? null;
                $sources = is_array($result) && is_array($result['sources'] ?? null) ? $result['sources'] : [];
                $subtitles = is_array($result) && is_array($result['subtitles'] ?? null) ? $result['subtitles'] : [];

                if (! is_array($result) || ($sources === [] && $subtitles === [])) {
                    if ($target['video']) {
                        $stillMissingVideo++;
                    }

                    if ($target['subtitle']) {
                        $stillMissingSubtitles++;
                    }

                    $error = is_array($result) ? ($result['error'] ?? 'no results') : 'no results';
                    Log::warn('    ep '.$number.': '.$error);

                    continue;
                }

                $subtitleCount = 0;

                if ($target['video']) {
                    if ($sources !== []) {
                        $stored = $this->storeOne($target['id'], $result);
                        $subtitleCount = $stored['subtitles'];

                        if ($stored['quality'] !== null) {
                            $importedSources++;
                        } else {
                            $stillMissingVideo++;
                        }
                    } else {
                        $stillMissingVideo++;
                    }
                }

                if ($target['subtitle'] && $subtitleCount === 0 && $subtitles !== []) {
                    $subtitleCount = $this->storeSubtitles($target['id'], $result);
                }

                $importedSubtitles += $subtitleCount;

                if ($target['subtitle'] && ! $this->episodeHasSubtitles($target['id'])) {
                    $stillMissingSubtitles++;
                }
            }

            usleep(200000);
        }

        $this->stats['sources'] += $importedSources;
        $this->stats['subtitles'] += $importedSubtitles;
        $this->stats['episodes_without_sources'] += $stillMissingVideo;
        $this->stats['episodes_without_subtitles'] += $stillMissingSubtitles;

        Log::info("  sources imported: {$importedSources}; subtitles imported: {$importedSubtitles}");
        Log::info("  episodes still missing video: {$stillMissingVideo}; missing subtitles: {$stillMissingSubtitles}");
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function episodesWithoutSubSource(int $animeId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT e.id, e.number
             FROM episodes e
             WHERE e.anime_id = :anime_id
               AND e.deleted_at IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM episode_sources s
                   WHERE s.episode_id = e.id AND s.language = 'sub'
               )
             ORDER BY e.number"
        );
        $stmt->execute([':anime_id' => $animeId]);

        return $stmt->fetchAll();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function episodesWithoutSubtitle(int $animeId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT e.id, e.number
             FROM episodes e
             WHERE e.anime_id = :anime_id
               AND e.deleted_at IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM subtitles t
                   WHERE t.episode_id = e.id AND t.language IN ('en', 'ja')
               )
             ORDER BY e.number"
        );
        $stmt->execute([':anime_id' => $animeId]);

        return $stmt->fetchAll();
    }

    /**
     * @param array<string,mixed> $result
     * @return array{quality:?string,subtitles:int}
     */
    private function storeOne(int $episodeId, array $result): array
    {
        $sources = $this->normalizeSources(is_array($result['sources'] ?? null) ? $result['sources'] : []);

        if ($sources === []) {
            return ['quality' => null, 'subtitles' => 0];
        }

        $selected = null;

        foreach ($sources as $source) {
            if ((string) $source['quality'] === '720p') {
                $selected = $source;

                break;
            }
        }

        if ($selected === null) {
            $selected = $sources[0];
        }

        $headersJson = $selected['headers'] === null
            ? null
            : json_encode($selected['headers'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $metadataJson = $selected['metadata'] === null
            ? null
            : json_encode($selected['metadata'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($headersJson === false) {
            $headersJson = null;
        }

        if ($metadataJson === false) {
            $metadataJson = null;
        }

        $now = $this->now();
        $expiresAt = gmdate('Y-m-d H:i:s', time() + 6 * 3600);

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare('INSERT INTO episode_sources (
                    episode_id, video_server_id, label, quality, url, headers, metadata,
                    provider, expires_at, type, language, is_active, sort_order, created_at, updated_at
                ) VALUES (
                    :episode_id, NULL, :label, :quality, :url, :headers, :metadata,
                    :provider, :expires_at, :type, :language, :is_active, 0, :created_at, :updated_at
                )');

            $stmt->execute([
                ':episode_id' => $episodeId,
                ':label'      => $selected['label'],
                ':quality'    => $selected['quality'],
                ':url'        => $selected['url'],
                ':headers'    => $headersJson,
                ':metadata'   => $metadataJson,
                ':provider'   => $selected['provider'],
                ':expires_at' => $expiresAt,
                ':type'       => $selected['type'],
                ':language'   => $selected['language'],
                ':is_active'  => $selected['is_active'] ? 'true' : 'false',
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);

            $subtitleCount = $this->insertMissingSubtitles($episodeId, $result);

            $this->pdo->commit();

            return ['quality' => (string) $selected['quality'], 'subtitles' => $subtitleCount];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            Log::warn('  storeOne failed for episode '.$episodeId.': '.$e->getMessage());

            return ['quality' => null, 'subtitles' => 0];
        }
    }

    /**
     * @param array<string,mixed> $result
     */
    private function storeSubtitles(int $episodeId, array $result): int
    {
        $subtitles = is_array($result['subtitles'] ?? null) ? $result['subtitles'] : [];

        if ($subtitles === []) {
            return 0;
        }

        try {
            $this->pdo->beginTransaction();

            $count = $this->insertMissingSubtitles($episodeId, $result);

            $this->pdo->commit();

            return $count;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            Log::warn('  storeSubtitles failed for episode '.$episodeId.': '.$e->getMessage());

            return 0;
        }
    }

    /**
     * @param array<string,mixed> $result
     */
    private function insertMissingSubtitles(int $episodeId, array $result): int
    {
        $subtitles = $this->normalizeSubtitles(is_array($result['subtitles'] ?? null) ? $result['subtitles'] : []);

        if ($subtitles === []) {
            return 0;
        }

        $existingStmt = $this->pdo->prepare(
            "SELECT DISTINCT language FROM subtitles
             WHERE episode_id = :episode_id AND language IN ('en', 'ja')"
        );
        $existingStmt->execute([':episode_id' => $episodeId]);

        $existing = [];
        foreach ($existingStmt->fetchAll() as $row) {
            $existing[(string) $row['language']] = true;
        }

        $subtitleStmt = $this->pdo->prepare('INSERT INTO subtitles (
                episode_id, language, label, file_path, is_default, created_at, updated_at
            ) VALUES (
                :episode_id, :language, :label, :file_path, :is_default, :created_at, :updated_at
            )');

        $now = $this->now();
        $inserted = 0;

        foreach ($subtitles as $subtitle) {
            $language = (string) ($subtitle['language'] ?? '');

            if ($language === '' || isset($existing[$language])) {
                continue;
            }

            $subtitleStmt->execute([
                ':episode_id' => $episodeId,
                ':language'   => $language,
                ':label'      => $subtitle['label'],
                ':file_path'  => $subtitle['file_path'],
                ':is_default' => $subtitle['is_default'] ? 'true' : 'false',
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);

            $existing[$language] = true;
            $inserted++;
        }

        return $inserted;
    }

    private function episodeHasSubtitles(int $episodeId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM subtitles
             WHERE episode_id = :episode_id AND language IN ('en', 'ja')
             LIMIT 1"
        );
        $stmt->execute([':episode_id' => $episodeId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array<int,mixed> $sources
     * @return array<int,array<string,mixed>>
     */
    private function normalizeSources(array $sources): array
    {
        $normalized = [];
        $seen = [];

        foreach ($sources as $source) {
            if (! is_array($source)) {
                continue;
            }

            $url = (string) ($source['url'] ?? '');

            if ($url === '' || isset($seen[$url]) || ! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }

            if (preg_match('/\.(replace|replaceAll|toString|split|join|concat)\(/', $url)) {
                continue;
            }

            $seen[$url] = true;

            $metadata = isset($source['metadata']) && is_array($source['metadata']) ? $source['metadata'] : null;
            $quality = (string) ($source['quality'] ?? '720p');
            $headers = $source['headers'] ?? null;
            $type = (string) ($source['type'] ?? 'hls');

            if (! in_array($type, ['hls', 'mp4', 'embed', 'dash'], true)) {
                $type = 'hls';
            }

            $language = (string) ($source['language'] ?? 'sub');
            if ($language === '') {
                $language = 'sub';
            }

            $normalized[] = [
                'label'      => (string) ($source['label'] ?? $quality),
                'quality'    => in_array($quality, ['360p', '480p', '720p', '1080p', '4K'], true) ? $quality : '720p',
                'url'        => $url,
                'headers'    => is_array($headers) ? $headers : null,
                'metadata'   => $metadata,
                'provider'   => (string) ($source['provider'] ?? ($metadata['provider'] ?? '')),
                'is_active'  => (bool) ($source['is_active'] ?? true),
                'type'       => $type,
                'language'   => $language,
            ];
        }

        return $normalized;
    }

    /**
     * @param array<int,mixed> $subtitles
     * @return array<int,array<string,mixed>>
     */
    private function normalizeSubtitles(array $subtitles): array
    {
        $candidates = [];
        $seen = [];
        $position = 0;

        foreach ($subtitles as $subtitle) {
            if (! is_array($subtitle)) {
                continue;
            }

            $filePath = (string) ($subtitle['file_path'] ?? '');
            $language = $this->normalizeLanguage($subtitle['language'] ?? 'en');

            if ($filePath === '' || $language === null) {
                continue;
            }

            $key = $language.':'.$this->subtitleKey($filePath);

            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $label = (string) ($subtitle['label'] ?? strtoupper($language));
            $isDefault = (bool) ($subtitle['is_default'] ?? $subtitle['default'] ?? false);
            $format = strtolower((string) pathinfo((string) parse_url($filePath, PHP_URL_PATH), PATHINFO_EXTENSION));

            $score = $isDefault ? 1000 : 0;
            if (! $isDefault && in_array($format, ['vtt', 'srt'], true)) {
                $score += 50;
            }
            if (preg_match('/sign|song|ai|dubtitle/i', $label)) {
                $score -= 200;
            }

            $candidates[$language][] = [
                'language'   => $language,
                'label'      => $label,
                'file_path'  => $filePath,
                'is_default' => $isDefault,
                'score'      => $score,
                'position'   => $position++,
            ];
        }

        $selected = [];

        foreach (['en', 'ja'] as $language) {
            $items = $candidates[$language] ?? [];

            if ($items === []) {
                continue;
            }

            usort($items, function (array $a, array $b): int {
                return [$b['score'], $a['position']] <=> [$a['score'], $b['position']];
            });

            $chosen = $items[0];
            $chosen['is_default'] = $language === 'en' || ($language === 'ja' && ! isset($candidates['en']));

            unset($chosen['score'], $chosen['position']);

            $selected[] = $chosen;
        }

        return $selected;
    }

    private function normalizeLanguage($language): ?string
    {
        $value = strtolower((string) $language);

        if (str_starts_with($value, 'ja') || str_starts_with($value, 'jp')) {
            return 'ja';
        }

        if (str_starts_with($value, 'en')) {
            return 'en';
        }

        return null;
    }

    private function subtitleKey(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return strtolower(basename($path));
    }

    private function flushCache(): void
    {
        $store = (string) (Env::get('CACHE_STORE', 'file') ?? 'file');
        Log::info("Flushing cache (store={$store})...");

        if ($store === 'file') {
            $directory = dirname(__DIR__, 2).'/storage/framework/cache/data';

            if (is_dir($directory)) {
                $this->deleteDirectoryContents($directory);
                Log::info('  cleared file cache directory');
            } else {
                Log::warn('  cache directory not found: '.$directory);
            }

            return;
        }

        if ($store === 'database') {
            try {
                $this->pdo->exec('DELETE FROM cache');
                Log::info('  cleared cache table');
            } catch (Throwable $e) {
                Log::warn('  cache table flush failed: '.$e->getMessage());
            }

            return;
        }

        Log::warn('  unsupported cache store; skipping');
    }

    private function deleteDirectoryContents(string $directory): void
    {
        $items = @scandir($directory);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || $item === '.gitignore') {
                continue;
            }

            $path = $directory.'/'.$item;

            if (is_dir($path)) {
                $this->deleteDirectoryContents($path);
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }
    }

    private function printSummary(): void
    {
        Log::info(str_repeat('=', 60));
        Log::info('Summary');

        if (! empty($this->options['dry_run'])) {
            Log::info('  anime planned            : '.$this->stats['anime_planned']);
        }

        Log::info('  anime imported           : '.$this->stats['anime_imported']);

        if ($this->stats['anime_repaired'] > 0) {
            Log::info('  anime repaired           : '.$this->stats['anime_repaired']);
        }

        Log::info('  anime skipped            : '.$this->stats['anime_skipped']);
        Log::info('  anime failed             : '.$this->stats['failed_anime']);
        Log::info('  episodes inserted        : '.$this->stats['episodes_created']);
        Log::info('  sources inserted         : '.$this->stats['sources']);
        Log::info('  subtitles inserted       : '.$this->stats['subtitles']);

        if ($this->stats['episodes_without_sources'] > 0) {
            Log::info('  episodes without video   : '.$this->stats['episodes_without_sources']);
        }

        if ($this->stats['episodes_without_subtitles'] > 0) {
            Log::info('  episodes without subtitle: '.$this->stats['episodes_without_subtitles']);
        }
    }

    private function slugify(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if ($ascii !== false && $ascii !== '') {
                $value = $ascii;
            }
        }

        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/', '-', $value);

        return trim((string) $value, '-');
    }

    private function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
