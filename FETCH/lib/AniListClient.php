<?php

/**
 * AniList GraphQL client.
 *
 * Mirrors App\Services\AniListCatalogService so imports look identical to the
 * admin import flow.
 */
class AniListClient
{
    private string $url;

    private int $timeout;

    private string $lastError = '';

    public function __construct(string $url, int $timeout = 12)
    {
        $this->url = rtrim($url, '/');
        $this->timeout = $timeout;
    }

    public function lastError(): string
    {
        return $this->lastError;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function popular(int $page = 1, int $perPage = 10): array
    {
        $query = <<<'GQL'
            query ($page: Int, $perPage: Int) {
                Page(page: $page, perPage: $perPage) {
                    media(type: ANIME, sort: [TRENDING_DESC, POPULARITY_DESC], isAdult: false) {
                        id
                        idMal
                        title { romaji english native }
                        coverImage { extraLarge large }
                        format
                        episodes
                        averageScore
                        status
                    }
                }
            }
            GQL;

        $data = $this->graphql($query, [
            'page'    => max(1, $page),
            'perPage' => max(1, min(50, $perPage)),
        ]);

        if ($data === null) {
            return [];
        }

        $media = $data['Page']['media'] ?? [];
        $parsed = [];

        foreach (is_array($media) ? $media : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $malId = (int) ($item['idMal'] ?? 0);
            if ($malId <= 0) {
                continue;
            }

            $title = $item['title']['romaji'] ?? $item['title']['english'] ?? 'Unknown';
            $score = $item['averageScore'] ?? null;

            $parsed[] = [
                'mal_id'        => $malId,
                'anilist_id'    => (int) ($item['id'] ?? 0),
                'title'         => (string) $title,
                'title_english' => $item['title']['english'] ?? null,
                'image'         => $item['coverImage']['extraLarge'] ?? $item['coverImage']['large'] ?? null,
                'type'          => $this->mapType((string) ($item['format'] ?? '')),
                'episodes'      => $item['episodes'] ?? null,
                'score'         => $score !== null ? round(((int) $score) / 10, 1) : 0,
                'status'        => $this->mapStatus((string) ($item['status'] ?? '')),
            ];
        }

        return $parsed;
    }

    public function getByMalId(int $malId): ?array
    {
        $query = <<<'GQL'
            query ($idMal: Int) {
                Media(idMal: $idMal, type: ANIME) {
                    id
                    idMal
                    title { romaji english native }
                    description(asHtml: false)
                    coverImage { extraLarge large }
                    bannerImage
                    format
                    status
                    season
                    seasonYear
                    startDate { year month day }
                    endDate { year month day }
                    episodes
                    duration
                    isAdult
                    source
                    averageScore
                    popularity
                    favourites
                    genres
                    studios(isMain: true) { edges { isMain node { name } } }
                }
            }
            GQL;

        $data = $this->graphql($query, ['idMal' => $malId]);

        if ($data === null) {
            return null;
        }

        $media = $data['Media'] ?? null;

        return is_array($media) ? $media : null;
    }

    /**
     * @return array<string,mixed>
     */
    public function parseAnimeData(array $data, ?int $fallbackMalId = null): array
    {
        $title = $data['title']['romaji'] ?? $data['title']['english'] ?? $data['title']['native'] ?? 'Unknown';
        $startDate = $this->dateString($data['startDate'] ?? null);
        $endDate = $this->dateString($data['endDate'] ?? null);
        $score = $data['averageScore'] ?? null;

        $studios = [];
        foreach ($data['studios']['edges'] ?? [] as $edge) {
            $name = $edge['node']['name'] ?? null;
            if ($name) {
                $studios[] = ['name' => (string) $name];
            }
        }

        $genres = [];
        foreach ($data['genres'] ?? [] as $genre) {
            if (is_string($genre) && $genre !== '') {
                $genres[] = ['name' => $genre];
            }
        }

        return [
            'mal_id'          => (int) ($data['idMal'] ?? 0) ?: (int) $fallbackMalId,
            'anilist_id'      => (int) ($data['id'] ?? 0),
            'title'           => (string) $title,
            'title_english'   => $data['title']['english'] ?? null,
            'title_japanese'  => $data['title']['native'] ?? null,
            'slug'            => $this->slugify((string) $title),
            'synopsis'        => ! empty($data['description']) ? strip_tags((string) $data['description']) : null,
            'cover_image'     => $data['coverImage']['extraLarge'] ?? $data['coverImage']['large'] ?? null,
            'banner_image'    => $data['bannerImage'] ?? null,
            'trailer_url'     => null,
            'type'            => $this->mapType((string) ($data['format'] ?? '')),
            'status'          => $this->mapStatus((string) ($data['status'] ?? '')),
            'season'          => isset($data['season']) ? ucfirst(strtolower((string) $data['season'])) : null,
            'year'            => $data['seasonYear'] ?? $data['startDate']['year'] ?? null,
            'aired_from'      => $startDate,
            'aired_to'        => $endDate,
            'episodes_count'  => $data['episodes'] ?? null,
            'episode_duration' => $data['duration'] ?? null,
            'rating'          => $this->mapRating(! empty($data['isAdult']) ? 'RX' : ''),
            'source'          => $data['source'] ?? null,
            'score'           => $score !== null ? round(((int) $score) / 10, 2) : 0,
            'score_count'     => 0,
            'popularity'      => $data['popularity'] ?? 0,
            'rank'            => null,
            'favorites_count' => $data['favourites'] ?? 0,
            'genres'          => $genres,
            'studios'         => $studios,
        ];
    }

    private function graphql(string $query, array $variables): ?array
    {
        $this->lastError = '';
        $body = json_encode(['query' => $query, 'variables' => $variables]);

        if ($body === false) {
            $this->lastError = 'Unable to encode AniList payload';

            return null;
        }

        $response = null;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $response = Http::postJson(
                $this->url,
                $body,
                ['Accept: application/json', 'Content-Type: application/json'],
                3,
                $this->timeout
            );

            if (($response['status'] ?? 0) === 429) {
                sleep(2);

                continue;
            }

            break;
        }

        if ($response === null || ! $response['ok'] || ! is_array($response['json'])) {
            $detail = $response['error'] ?? '';
            $status = (int) ($response['status'] ?? 0);
            $this->lastError = 'AniList request failed'.($status > 0 ? ' (HTTP '.$status.')' : '').($detail !== '' ? ': '.$detail : '');

            return null;
        }

        $json = $response['json'];

        if (! empty($json['errors'][0]['message'])) {
            $this->lastError = 'AniList GraphQL: '.$json['errors'][0]['message'];

            return null;
        }

        $data = $json['data'] ?? null;

        if (! is_array($data)) {
            $this->lastError = 'AniList returned no data';

            return null;
        }

        return $data;
    }

    private function dateString(?array $date): ?string
    {
        if (empty($date['year'])) {
            return null;
        }

        return sprintf(
            '%04d-%02d-%02d',
            (int) $date['year'],
            (int) ($date['month'] ?? 1),
            (int) ($date['day'] ?? 1)
        );
    }

    private function mapType(string $format): string
    {
        switch (strtoupper($format)) {
            case 'MOVIE':
                return 'Movie';
            case 'OVA':
                return 'OVA';
            case 'ONA':
                return 'ONA';
            case 'SPECIAL':
                return 'Special';
            case 'MUSIC':
                return 'Music';
            default:
                return 'TV';
        }
    }

    private function mapStatus(string $status): string
    {
        switch (strtoupper($status)) {
            case 'RELEASING':
                return 'ongoing';
            case 'FINISHED':
            case 'CANCELED':
                return 'completed';
            default:
                return 'upcoming';
        }
    }

    private function mapRating(string $rating): string
    {
        switch (strtoupper($rating)) {
            case 'G':
                return 'G';
            case 'PG':
                return 'PG';
            case 'PG13':
                return 'PG-13';
            case 'R17':
                return 'R';
            case 'R':
                return 'R+';
            case 'RX':
                return 'Rx';
            default:
                return 'PG-13';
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
}
