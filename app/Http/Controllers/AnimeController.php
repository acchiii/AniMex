<?php

namespace App\Http\Controllers;

use App\Models\AdPosition;
use App\Models\Anime;
use App\Models\Comment;
use App\Models\Download;
use App\Models\Episode;
use App\Models\EpisodeSource;
use App\Models\Favorite;
use App\Models\Genre;
use App\Models\Studio;
use App\Models\Subtitle;
use App\Models\WatchHistory;
use App\Jobs\GenerateEpisodeDownload;
use App\Services\AnivexaVideoSourceService;
use App\Services\EpisodeSourceRefreshService;
use App\Services\EpisodeSourceStoreService;
use App\Services\JimakuService;
use App\Services\OpenSubtitlesService;
use App\Services\VercelBlobService;
use App\Services\ViewTrackerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Helper function for auth check */
function user_check(): bool
{
    return Auth::check();
}

/** Helper function to get user id */
function user_id(): ?int
{
    return Auth::id();
}

class AnimeController extends Controller
{
    private const MAX_PROXY_BODY_BYTES = 16000000;

    // ─── Main Pages ────────────────────────────────────────────────────────────────

    public function index(Request $request)
    {
        $query = Anime::query()->with(['genres', 'studio']);

        // Filters
        if ($request->has('genre') && $request->genre) {
            $query->whereHas('genres', function ($q) use ($request) {
                $q->where('slug', $request->genre);
            });
        }

        if ($request->has('type') && $request->type) {
            $query->where('type', $request->type);
        }

        if ($request->has('status') && $request->status) {
            $query->where('status', $request->status);
        }

        if ($request->has('year') && $request->year) {
            $query->where('year', $request->year);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $needle = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($needle) {
                $q->whereRaw('LOWER(title) like ?', [$needle])
                    ->orWhereRaw('LOWER(title_english) like ?', [$needle])
                    ->orWhereRaw('LOWER(title_japanese) like ?', [$needle])
                    ->orWhereRaw('LOWER(synopsis) like ?', [$needle]);
            });
        }

        // Sorting
        $sortBy = $request->get('sort', 'created_at');
        $sortOrder = $request->get('order', 'desc');
        $allowedSorts = ['title', 'year', 'rating', 'views_count', 'created_at'];

        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortOrder === 'asc' ? 'asc' : 'desc');
        }

        $anime = $query->paginate(24)->withQueryString();

        return view('anime.index', compact('anime'));
    }

    public function show(string $slug, ViewTrackerService $viewTracker)
    {
        $anime = Anime::where('slug', $slug)
            ->with(['genres', 'studio', 'episodes' => function ($q) {
                $q->orderBy('number')->withCount('sources');
            }])
            ->firstOrFail();

        // Related anime
        $related = Anime::whereHas('genres', function ($q) use ($anime) {
            $q->whereIn('genres.id', $anime->genres->pluck('id'));
        })
            ->where('id', '!=', $anime->id)
            ->limit(6)
            ->get();

        // User interactions
        $isFavorite = false;
        $userWatchProgress = null;

        if (auth()->check()) {
            $userId = auth()->id();
            $isFavorite = Favorite::where('anime_id', $anime->id)
                ->where('user_id', $userId)
                ->exists();
        }

        $viewTracker->track($anime);

        return view('anime.show', compact('anime', 'related', 'isFavorite', 'userWatchProgress'));
    }

    public function stream(string $slug, int $episodeNumber)
    {
        $anime = Anime::where('slug', $slug)->firstOrFail();

        $episode = Episode::where('anime_id', $anime->id)
            ->where('number', $episodeNumber)
            ->firstOrFail();

        $sourceTraceId = $this->sourceTraceId();
        $sourceLookupStartedAt = microtime(true);
        $this->traceSourceRetrieval($sourceTraceId, 'stream.database_lookup.started', [
            'anime_id' => $anime->id,
            'episode_id' => $episode->id,
            'episode_number' => $episodeNumber,
        ]);

        try {
            $episode->load(['sources' => function ($q) {
                $q->usable()
                    ->where('language', 'sub')
                    ->orderByRaw("CASE WHEN quality = '720p' THEN 0 ELSE 1 END")
                    ->orderBy('failure_count')
                    ->orderByDesc('quality')
                    ->limit(1);
            }, 'subtitles']);
        } catch (Throwable $e) {
            $this->traceSourceRetrieval($sourceTraceId, 'stream.database_lookup.failed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'exception' => get_class($e),
                'code' => (string) $e->getCode(),
            ]);

            throw $e;
        }

        $sourcesPending = $episode->sources->isEmpty();
        $this->traceSourceRetrieval($sourceTraceId, 'stream.database_lookup.completed', [
            'anime_id' => $anime->id,
            'episode_id' => $episode->id,
            'usable_source_count' => $episode->sources->count(),
            'subtitle_count' => $episode->subtitles->count(),
            'sources_pending' => $sourcesPending,
            'duration_ms' => (int) round((microtime(true) - $sourceLookupStartedAt) * 1000),
        ]);

        // All episodes for the episode list
        $episodes = $anime->episodes()->orderBy('number')->get(['id', 'anime_id', 'number', 'title', 'is_filler']);

        // Next/Previous episodes
        $nextEpisode = $episodes->firstWhere('number', '>', $episodeNumber);
        $prevEpisode = $episodes->last(fn ($ep) => $ep->number < $episodeNumber);

        // Update watch history
        if (auth()->check()) {
            $userId = auth()->id();
            WatchHistory::updateOrCreate(
                ['user_id' => $userId, 'episode_id' => $episode->id],
                ['anime_id' => $anime->id, 'watched_at' => now()]
            );
        }

        // Ads
        $bannerAd = null;
        $user = auth()->user();
        if (! $user || ! $user->isPremium()) {
            $position = AdPosition::where('key', 'episode_overlay')->first();
            if ($position) {
                $bannerAd = $position->getActiveAd($user);
            }
        }

        return view('anime.stream', compact('episode', 'anime', 'episodes', 'nextEpisode', 'prevEpisode', 'bannerAd', 'sourcesPending'));
    }

    public function sources(Request $request, Anime $anime, Episode $episode)
    {
        abort_if($episode->anime_id !== $anime->id, 404);

        $sourceTraceId = $this->sourceTraceId();
        $requestStartedAt = microtime(true);
        $expiredSourceId = (int) $request->query('expired', 0);
        $this->traceSourceRetrieval($sourceTraceId, 'sources.request.started', [
            'anime_id' => $anime->id,
            'episode_id' => $episode->id,
            'episode_number' => (int) $episode->number,
            'expired_source_id' => $expiredSourceId,
        ]);

        try {
            $refreshStartedAt = microtime(true);
            $this->refreshExpiredSourcesIfNeeded($anime, $episode, $expiredSourceId);
            $this->traceSourceRetrieval($sourceTraceId, 'sources.expired_refresh.completed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'duration_ms' => (int) round((microtime(true) - $refreshStartedAt) * 1000),
            ]);

            $status = $this->fetchSourcesOnTheFly($anime, $episode, $sourceTraceId);
            $this->traceSourceRetrieval($sourceTraceId, 'sources.resolution.completed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'status' => $status['status'] ?? 'unknown',
            ]);
            if (($status['status'] ?? '') !== 'ready') {
                $this->traceSourceRetrieval($sourceTraceId, 'sources.response.completed', [
                    'anime_id' => $anime->id,
                    'episode_id' => $episode->id,
                    'status' => $status['status'] ?? 'unknown',
                    'duration_ms' => (int) round((microtime(true) - $requestStartedAt) * 1000),
                ]);

                return response()->json($status);
            }

            $subtitleRefreshStartedAt = microtime(true);
            $this->refreshSubtitles($anime, $episode, (int) $episode->number);
            $this->traceSourceRetrieval($sourceTraceId, 'sources.subtitle_refresh.completed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'duration_ms' => (int) round((microtime(true) - $subtitleRefreshStartedAt) * 1000),
            ]);

            $payload = $this->buildSourcesPayload($anime, $episode);
            $this->traceSourceRetrieval($sourceTraceId, 'sources.response.completed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'status' => $payload['status'],
                'source_count' => count($payload['sources']),
                'subtitle_count' => count($payload['subtitles']),
                'duration_ms' => (int) round((microtime(true) - $requestStartedAt) * 1000),
            ]);

            return response()->json($payload);
        } catch (Throwable $e) {
            $this->traceSourceRetrieval($sourceTraceId, 'sources.request.failed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'exception' => get_class($e),
                'code' => (string) $e->getCode(),
                'duration_ms' => (int) round((microtime(true) - $requestStartedAt) * 1000),
            ]);

            throw $e;
        }
    }

    public function monetagPostback(Request $request)
    {
        $configuredSecret = (string) config('ads.monetag.postback_secret', '');
        $providedSecret = (string) $request->query('secret', '');
        if ($configuredSecret === '' || ! hash_equals($configuredSecret, $providedSecret)) {
            return response('Forbidden', 403);
        }

        if ($request->query('reward_event_type') !== 'valued') {
            return response()->json(['status' => 'ignored']);
        }

        $ymid = $this->cleanMonetagYmid((string) $request->query('ymid', ''));
        if ($ymid === '') {
            return response()->json(['error' => 'Missing ymid'], 422);
        }

        Cache::put($this->monetagRewardCacheKey($ymid), [
            'source' => 'postback',
            'zone_id' => (string) $request->query('zone_id', ''),
            'at' => now()->timestamp,
        ], now()->addMinutes(15));

        return response()->json(['status' => 'ok']);
    }

    public function monetagRewardToken(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'Please log in to watch the ad'], 401);
        }

        $data = $request->validate([
            'ymid' => 'required|string|max:120',
            'event' => 'sometimes|array',
        ]);

        $ymid = $this->cleanMonetagYmid($data['ymid']);
        if ($ymid === '') {
            return response()->json(['error' => 'Invalid ad reference'], 422);
        }

        $cacheKey = $this->monetagRewardCacheKey($ymid);
        $confirmed = Cache::has($cacheKey);
        $event = is_array($data['event'] ?? null) ? $data['event'] : [];

        if (! $confirmed && ($event['reward_event_type'] ?? null) === 'valued') {
            Cache::put($cacheKey, ['source' => 'frontend', 'at' => now()->timestamp], now()->addMinutes(15));
            $confirmed = true;
        }

        if (! $confirmed && ! empty($event['completed']) && ($event['source'] ?? null) === 'direct_link') {
            $configuredZone = (string) config('ads.monetag.direct_link.zone_id', '');
            $configuredUrl = (string) config('ads.monetag.direct_link.url', '');
            $providedZone = (string) ($event['zone_id'] ?? '');
            $providedUrl = (string) ($event['url'] ?? '');

            if ($providedZone !== $configuredZone || $providedUrl !== $configuredUrl) {
                return response()->json(['error' => 'Invalid ad source'], 403);
            }

            Cache::put($cacheKey, [
                'source' => 'direct_link',
                'zone_id' => $configuredZone,
                'url' => $configuredUrl,
                'at' => now()->timestamp,
            ], now()->addMinutes(15));
            $confirmed = true;
        }

        if (! $confirmed) {
            return response()->json(['error' => 'Ad reward was not confirmed'], 403);
        }

        $tokenId = (string) Str::uuid();
        $payload = [
            'u' => (int) Auth::id(),
            'ymid' => $ymid,
            'jti' => $tokenId,
            'exp' => now()->addMinutes(10)->timestamp,
        ];
        Cache::put($this->monetagTokenCacheKey($tokenId), [
            'u' => (int) Auth::id(),
            'exp' => $payload['exp'],
        ], now()->addMinutes(10));
        Cache::forget($cacheKey);

        return response()->json(['token' => Crypt::encryptString(json_encode($payload))]);
    }

    public function downloadEpisode(Request $request, Anime $anime, Episode $episode)
    {
        abort_if($episode->anime_id !== $anime->id, 404);

        $user = Auth::user();
        if (! $user) {
            return response()->json(['error' => 'Please log in to download episodes'], 401);
        }

        if ((string) config('services.vercel_blob.token', '') === '') {
            return response()->json(['error' => 'Episode downloads are not configured yet'], 503);
        }

        $data = $request->validate([
            'source_id' => 'required|integer',
            'ad_token' => 'sometimes|string',
        ]);

        if (! $user->isPremium() && ! $this->validMonetagAdToken($data['ad_token'] ?? null)) {
            return response()->json(['error' => 'Watch the rewarded ad to unlock this download'], 403);
        }

        app(EpisodeSourceRefreshService::class)->refreshIfStale($anime, $episode);

        $source = EpisodeSource::where('id', $data['source_id'])
            ->where('episode_id', $episode->id)
            ->first()
            ?? EpisodeSource::where('episode_id', $episode->id)
                ->where('type', 'hls')
                ->orderByDesc('quality')
                ->first();

        if (! $source) {
            return response()->json(['error' => 'No downloadable source is available'], 404);
        }

        if ($source->type !== 'hls') {
            return response()->json(['error' => 'This source cannot be downloaded'], 422);
        }

        $download = Download::firstOrNew([
            'user_id' => $user->id,
            'episode_id' => $episode->id,
            'quality' => $source->quality,
        ]);

        if ($download->exists && $download->status === 'ready'
            && $download->download_url
            && $download->expires_at?->isFuture()) {
            return response()->json($this->episodeDownloadPayload($download, $anime, $episode));
        }

        if ($download->exists
            && in_array($download->status, ['pending', 'processing'], true)
            && $download->updated_at?->isAfter(now()->subMinutes(30))) {
            return response()->json(
                $this->episodeDownloadPayload($download, $anime, $episode),
                202
            );
        }

        if ($download->exists && $download->download_url) {
            if (! app(VercelBlobService::class)->delete($download->download_url)) {
                Log::warning('Expired episode download could not be deleted from Vercel Blob', [
                    'download_id' => $download->id,
                ]);
            }
        }

        $download->forceFill([
            'status' => 'pending',
            'file_size' => null,
            'download_url' => null,
            'expires_at' => null,
        ])->save();

        try {
            GenerateEpisodeDownload::dispatch($download->id, $source->id);
        } catch (Throwable $exception) {
            $download->forceFill(['status' => 'failed'])->save();
            Log::error('Episode download could not be queued', [
                'download_id' => $download->id,
                'exception' => $exception::class,
            ]);

            return response()->json(['error' => 'Could not queue the episode download'], 503);
        }

        $download->refresh();

        return response()->json(
            $this->episodeDownloadPayload($download, $anime, $episode),
            $download->status === 'ready' ? 200 : 202
        );
    }

    public function downloadStatus(Anime $anime, Episode $episode, Download $download)
    {
        abort_if($episode->anime_id !== $anime->id, 404);
        abort_unless(
            (int) $download->user_id === (int) Auth::id()
                && (int) $download->episode_id === (int) $episode->id,
            404
        );

        if ($download->status === 'ready' && $download->expires_at?->isPast()) {
            if ($download->download_url && ! app(VercelBlobService::class)->delete($download->download_url)) {
                Log::warning('Expired episode download could not be deleted from Vercel Blob', [
                    'download_id' => $download->id,
                ]);
            }
            $download->forceFill([
                'status' => 'failed',
                'download_url' => null,
                'file_size' => null,
            ])->save();
        }

        return response()->json($this->episodeDownloadPayload($download, $anime, $episode));
    }

    private function episodeDownloadPayload(Download $download, Anime $anime, Episode $episode): array
    {
        $downloadUrl = null;
        if ($download->status === 'ready' && $download->download_url) {
            $separator = str_contains($download->download_url, '?') ? '&' : '?';
            $downloadUrl = $download->download_url.$separator.'download=1';
        }

        return [
            'status' => $download->status,
            'url' => $downloadUrl,
            'status_url' => route('anime.download.status', [
                'anime' => $anime->slug,
                'episode' => $episode->id,
                'download' => $download->id,
            ]),
            'filename' => Str::slug($anime->title_english ?: $anime->title)
                .'-episode-'.$episode->display_number.'.mkv',
            'error' => $download->status === 'failed'
                ? 'Download failed. Please try again.'
                : null,
        ];
    }

    public function sourceFailed(EpisodeSource $source)
    {
        $source->increment('failure_count');
        $source->forceFill(['last_failed_at' => now()])->save();

        return response()->json(['status' => 'ok']);
    }

    private function refreshExpiredSourcesIfNeeded(Anime $anime, Episode $episode, int $expiredId = 0): void
    {
        $refreshService = app(EpisodeSourceRefreshService::class);

        if ($expiredId > 0) {
            $refreshService->refreshExpiredSource($anime, $episode, $expiredId);

            return;
        }

        if ($episode->sources()->usable()->where('language', 'sub')->exists()) {
            return;
        }

        $stale = $episode->sources()
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '<=', now());
            })
            ->orderBy('expires_at')
            ->first();

        if ($stale) {
            $refreshService->refreshExpiredSource($anime, $episode, (int) $stale->id);
        }
    }

    private function refreshSubtitles(Anime $anime, Episode $episode, int $episodeNumber): void
    {
        try {
            $hasCachedEnglish = $episode->subtitles()
                ->where('language', 'en')
                ->where('file_path', 'like', '%/subtitles/%')
                ->exists();
            $jimakuEnglishFound = $hasCachedEnglish;

            if (! $hasCachedEnglish && $anime->anilist_id) {
                $subs = app(JimakuService::class)->fetchSubtitles((int) $anime->anilist_id, $episodeNumber, 'en');
                if (! empty($subs)) {
                    $episode->subtitles()->where('language', 'en')->delete();
                    foreach ($subs as $sub) {
                        Subtitle::create(['episode_id' => $episode->id] + $sub);
                    }
                    if (($subs[0]['language'] ?? null) === 'en') {
                        $jimakuEnglishFound = true;
                    }
                }
            }

            if (! $jimakuEnglishFound && ! $hasCachedEnglish) {
                $episode->subtitles()->where('language', 'en')->delete();
                $os = app(OpenSubtitlesService::class);
                $subs = $os->fetchSubtitles(
                    $anime->title_english ?: $anime->title,
                    $os->guessSeason($episodeNumber),
                    $episodeNumber,
                    'en'
                );
                foreach ($subs as $sub) {
                    Subtitle::create(['episode_id' => $episode->id] + $sub);
                }
            }
        } catch (Throwable $e) {
            $this->safeLog('warning', 'Subtitle retrieval failed', [
                'anime' => $anime->id, 'episode' => $episode->id, 'error' => $e->getMessage(),
            ]);
        }
    }

    private function buildSourcesPayload(Anime $anime, Episode $episode): array
    {
        $episode->load(['sources' => function ($query) {
            $query->usable()
                ->where('language', 'sub')
                ->orderBy('failure_count')
                ->orderByDesc('quality');
        }, 'subtitles']);

        $sources = $episode->sources
            ->filter(fn ($source) => strtolower((string) $source->language) !== 'dub')
            ->sortBy(fn ($source) => [
                strtolower((string) $source->quality) === '720p' ? 0 : 1,
                ($source->type ?? 'mp4') === 'embed' ? 1 : 0,
                (int) $source->failure_count,
                $this->qualityRank($source->quality) * -1,
            ])
            ->take(1)
            ->values();

        $sourceWithHeaders = $sources->first(fn ($source) => ! empty($source->headers));
        $subtitleSourceId = $sourceWithHeaders?->id ?? $sources->first()?->id;
        $proxyUrl = route('proxy.subtitle');

        $normalizeLanguage = function ($language): ?string {
            $value = strtolower((string) $language);
            if (str_starts_with($value, 'ja') || str_starts_with($value, 'jp')) {
                return 'ja';
            }
            if (str_starts_with($value, 'en')) {
                return 'en';
            }

            return null;
        };

        $subtitles = $episode->subtitles
            ->map(function ($subtitle, $index) use ($normalizeLanguage) {
                return [
                    'language' => $normalizeLanguage($subtitle->language),
                    'label' => (string) $subtitle->label,
                    'file_path' => (string) $subtitle->file_path,
                    'is_default' => (bool) $subtitle->is_default,
                    'position' => $index,
                ];
            })
            ->filter(fn ($subtitle) => $subtitle['language'] !== null)
            ->sortBy(fn ($subtitle) => $subtitle['language'] === 'en' ? 0 : 1)
            ->unique('language')
            ->values()
            ->map(function ($subtitle) use ($proxyUrl, $subtitleSourceId) {
                $parsed = parse_url($subtitle['file_path']);
                $isExternal = $parsed && isset($parsed['host']) && $parsed['host'] !== request()->getHost();
                $subtitle['proxy_path'] = $isExternal
                    ? $proxyUrl.'?'.http_build_query(array_filter([
                        'url' => $subtitle['file_path'],
                        'source' => $subtitleSourceId,
                    ]))
                    : $subtitle['file_path'];
                unset($subtitle['position']);

                return $subtitle;
            })
            ->values()
            ->all();

        return [
            'status' => $sources->isEmpty() ? 'error' : 'ready',
            'error' => $sources->isEmpty() ? 'No subbed video sources available' : null,
            'sources' => $sources->map(fn ($source) => [
                'id' => $source->id,
                'url' => $source->url,
                'type' => $source->type ?? 'mp4',
                'headers' => $source->headers ?? [],
                'provider' => $source->provider,
                'metadata' => $source->metadata ?? [],
                'quality' => $source->quality,
                'label' => $source->label ?: $source->quality,
            ])->values()->all(),
            'subtitles' => $subtitles,
        ];
    }

    private function qualityRank(?string $quality): int
    {
        return match (strtolower((string) $quality)) {
            '4k', '2160p' => 2160,
            '1080p' => 1080,
            '720p' => 720,
            '480p' => 480,
            '360p' => 360,
            default => (int) preg_replace('/\D/', '', (string) $quality),
        };
    }

    private function fetchSourcesOnTheFly(Anime $anime, Episode $episode, ?string $traceId = null): array
    {
        $lock = null;
        $fetchStartedAt = microtime(true);
        $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.started', [
            'anime_id' => $anime->id,
            'episode_id' => $episode->id,
        ]);

        try {
            $lock = Cache::lock("sources:fetch:{$episode->id}", 60);
            if (! $lock->get()) {
                $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.lock_busy', [
                    'anime_id' => $anime->id,
                    'episode_id' => $episode->id,
                ]);

                return ['status' => 'pending'];
            }
            $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.lock_acquired', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
            ]);
        } catch (Throwable $e) {
            $lock = null;
            $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.lock_unavailable', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'exception' => get_class($e),
                'code' => (string) $e->getCode(),
            ]);
            $this->safeLog('warning', 'Source fetch lock unavailable; continuing without lock', [
                'anime' => $anime->id, 'episode' => $episode->id, 'error' => $e->getMessage(),
            ]);
        }

        try {
            $databaseLookupStartedAt = microtime(true);
            $hasUsableSource = $episode->sources()->usable()->where('language', 'sub')->exists();
            $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.database_lookup.completed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'source_found' => $hasUsableSource,
                'duration_ms' => (int) round((microtime(true) - $databaseLookupStartedAt) * 1000),
            ]);

            if ($hasUsableSource) {
                $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.completed', [
                    'anime_id' => $anime->id,
                    'episode_id' => $episode->id,
                    'source_path' => 'database',
                    'duration_ms' => (int) round((microtime(true) - $fetchStartedAt) * 1000),
                ]);

                return ['status' => 'ready'];
            }

            if (! $anime->anilist_id) {
                return ['status' => 'error', 'error' => 'This anime has no AniList ID for Anivexa source lookup'];
            }

            $service = app(AnivexaVideoSourceService::class);
            $title = $anime->title_english ?: $anime->title;
            $providerLookupStartedAt = microtime(true);
            $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.provider_lookup.started', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'provider' => 'Anivexa',
                'has_anilist_id' => true,
            ]);
            $result = $service->fetchSources(
                (int) $anime->anilist_id,
                (int) $episode->number,
                false,
                true
            );
            $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.provider_lookup.completed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'provider' => (string) ($result['provider'] ?? 'unknown'),
                'source_count' => is_array($result['sources'] ?? null) ? count($result['sources']) : 0,
                'subtitle_count' => is_array($result['subtitles'] ?? null) ? count($result['subtitles']) : 0,
                'has_error' => ! empty($result['error']),
                'duration_ms' => (int) round((microtime(true) - $providerLookupStartedAt) * 1000),
            ]);

            $subSources = collect($result['sources'] ?? [])
                ->filter(fn ($source) => is_array($source) && in_array(
                    strtolower(trim((string) ($source['language'] ?? 'sub'))),
                    ['sub', 'subbed'],
                    true
                ))
                ->values()
                ->all();

            if (! empty($result['error']) || empty($subSources)) {
                $error = empty($subSources) && empty($result['error'])
                    ? 'No subbed sources found'
                    : ($result['error'] ?? 'All providers returned no sources');
                $this->safeLog('warning', 'On-the-fly source fetch failed', [
                    'anime' => $anime->id, 'episode' => $episode->id, 'title' => $title,
                    'error' => $error,
                ]);
                $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.provider_lookup.empty', [
                    'anime_id' => $anime->id,
                    'episode_id' => $episode->id,
                    'subbed_source_count' => count($subSources),
                    'has_error' => ! empty($result['error']),
                ]);

                return ['status' => 'error', 'error' => $error];
            }

            $result['sources'] = $subSources;
            $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.database_store.started', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'candidate_source_count' => count($subSources),
                'subtitle_count' => is_array($result['subtitles'] ?? null) ? count($result['subtitles']) : 0,
            ]);
            $storedQuality = $this->storeSources($episode, $result);
            if ($storedQuality === null) {
                $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.database_store.empty', [
                    'anime_id' => $anime->id,
                    'episode_id' => $episode->id,
                ]);

                return ['status' => 'error', 'error' => 'Anivexa returned no valid subbed source'];
            }
            $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.database_store.completed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'source_count' => 1,
                'quality' => $storedQuality,
            ]);
            $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.completed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'source_path' => 'on_the_fly',
                'duration_ms' => (int) round((microtime(true) - $fetchStartedAt) * 1000),
            ]);

            return ['status' => 'ready'];
        } catch (Throwable $e) {
            $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.failed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'exception' => get_class($e),
                'code' => (string) $e->getCode(),
                'duration_ms' => (int) round((microtime(true) - $fetchStartedAt) * 1000),
            ]);
            $this->safeLog('error', 'On-the-fly source fetch failed unexpectedly', [
                'anime' => $anime->id, 'episode' => $episode->id, 'error' => $e->getMessage(),
            ]);

            return ['status' => 'error', 'error' => 'Could not check sources right now. Please try again.'];
        } finally {
            if ($lock !== null) {
                try {
                    $lock->release();
                    $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.lock_released', [
                        'anime_id' => $anime->id,
                        'episode_id' => $episode->id,
                    ]);
                } catch (Throwable $e) {
                    $this->traceSourceRetrieval($traceId, 'sources.on_the_fly.lock_release_failed', [
                        'anime_id' => $anime->id,
                        'episode_id' => $episode->id,
                        'exception' => get_class($e),
                        'code' => (string) $e->getCode(),
                    ]);
                    $this->safeLog('warning', 'Source fetch lock release failed', ['error' => $e->getMessage()]);
                }
            }
        }
    }

    private function sourceTraceId(): ?string
    {
        return config('app.debug') ? (string) Str::uuid() : null;
    }

    private function traceSourceRetrieval(?string $traceId, string $stage, array $context = []): void
    {
        if ($traceId === null) {
            return;
        }

        $this->safeLog('warning', 'Source retrieval trace', [
            'trace_id' => $traceId,
            'stage' => $stage,
        ] + $context);
    }

    private function storeSources($episode, array $result): ?string
    {
        return app(EpisodeSourceStoreService::class)->storeSingle($episode, $result, true);
    }

    // ─── API-like Actions (for AJAX) ────────────────────────────────────────────

    public function favorite(Request $request, int $animeId)
    {
        if (! auth()->check()) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $favorite = Favorite::firstOrNew([
            'anime_id' => $animeId,
            'user_id' => auth()->id(),
        ]);

        if ($favorite->exists) {
            $favorite->delete();

            return response()->json(['favorited' => false]);
        }

        $favorite->save();

        return response()->json(['favorited' => true]);
    }

    public function comments(Request $request, int $animeId)
    {
        $comments = Comment::where('anime_id', $animeId)
            ->whereNull('parent_id')
            ->with(['user', 'replies.user'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json($comments);
    }

    public function postComment(Request $request, int $animeId)
    {
        if (! auth()->check()) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $request->validate(['body' => 'required|string|max:1000']);

        $comment = Comment::create([
            'user_id' => auth()->id(),
            'anime_id' => $animeId,
            'body' => $request->body,
            'is_spoiler' => $request->boolean('is_spoiler', false),
        ]);

        return response()->json($comment->load('user'));
    }

    // ─── Browse/Filter Routes ─────────────────────────────────────────────

    public function genre(string $slug)
    {
        $slug = Str::lower($slug);
        $genre = Genre::whereRaw('LOWER(slug) = ?', [$slug])->firstOrFail();

        $anime = Anime::whereHas('genres', function ($q) use ($genre) {
            $q->where('genres.id', $genre->id);
        })
            ->orderByDesc('score')
            ->paginate(24);

        return view('anime.genre', compact('genre', 'anime'));
    }

    public function studio(string $slug)
    {
        $slug = Str::lower($slug);
        $studio = Studio::whereRaw('LOWER(slug) = ?', [$slug])->firstOrFail();

        $anime = $studio->anime()
            ->orderBy('year', 'desc')
            ->paginate(24);

        return view('anime.studio', compact('studio', 'anime'));
    }

    public function schedule()
    {
        $anime = Anime::where('status', 'ongoing')
            ->orderBy('title')
            ->with(['genres'])
            ->get()
            ->groupBy(fn ($a) => $a->season ? $a->season.' '.$a->year : 'Unknown');

        return view('anime.schedule', compact('anime'));
    }

    public function popular()
    {
        $anime = Anime::orderBy('views_count', 'desc')
            ->paginate(24);

        return view('anime.popular', compact('anime'));
    }

    public function recentlyAdded()
    {
        $anime = Anime::orderBy('created_at', 'desc')
            ->paginate(24);

        return view('anime.recent', compact('anime'));
    }

    public function saveProgress(Request $request)
    {
        $data = $request->validate([
            'episode_id' => 'required|exists:episodes,id',
            'progress' => 'required|integer|min:0',
            'duration' => 'required|integer|min:0',
        ]);

        if ($user = Auth::user()) {
            WatchHistory::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'episode_id' => $data['episode_id'],
                ],
                [
                    'anime_id' => Episode::find($data['episode_id'])?->anime_id,
                    'progress' => $data['progress'],
                    'duration' => $data['duration'],
                    'completed' => $data['progress'] > 0 && $data['duration'] > 0 && $data['progress'] >= $data['duration'] * 0.9,
                    'watched_at' => now(),
                ]
            );
        }

        return response('', 204);
    }

    public function proxySource(Request $request, EpisodeSource $source, ?string $path = null)
    {
        @set_time_limit(60);

        $baseUrl = dirname($source->url);
        $url = $path ? $this->resolveSegmentUrl($baseUrl, $path) : $source->url;
        $headers = $source->headers ?? [];
        $metadata = $this->sourceMetadata($source);

        if (! $this->isValidSourceUrl($url)) {
            return response('Invalid source URL', 502);
        }

        if ($source->type === 'embed' && ! $path) {
            return redirect()->away($url);
        }

        $defaultHeaders = [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
            'Accept' => '*/*',
            'Accept-Language' => 'en-US,en;q=0.9',
        ];

        if (empty($headers['Referer']) && empty($headers['referer'])) {
            $parsed = parse_url($url);
            $origin = ($parsed['scheme'] ?? 'https').'://'.($parsed['host'] ?? '');
            $defaultHeaders['Referer'] = $origin.'/';
        }

        $headers = array_merge($defaultHeaders, $headers);
        $client = Http::withHeaders($headers)->timeout(30);

        try {
            $range = $request->header('Range');

            $psrResponse = $client->send('GET', $url, [
                'headers' => $range ? ['Range' => $range] : [],
                'stream' => true,
            ])->toPsrResponse();

            $bodyStream = $psrResponse->getBody();
            $status = $psrResponse->getStatusCode();
            if ($status < 200 || $status >= 300) {
                if ($status !== 206) {
                    $errorBody = $bodyStream->getContents();
                    $bodyStream->close();
                    if ($status === 403 && str_contains($errorBody, 'Invalid token')) {
                        $source->forceFill(['expires_at' => now()->subSecond()])->save();

                        return response('Source expired', 410, [
                            'X-AniMex-Source-Error' => 'source-expired',
                            'X-AniMex-Source-Id' => (string) $source->id,
                        ]);
                    }

                    return response('', 502);
                }
            }

            $contentType = $psrResponse->getHeaderLine('Content-Type');
            $contentLength = $psrResponse->getHeaderLine('Content-Length');
            $contentRange = $psrResponse->getHeaderLine('Content-Range');

            $isHlsSource = $source->type === 'hls' || preg_match('/\.m3u8(?:[?#]|$)/i', $source->url) === 1;
            $isM3u8 = ($contentType && str_contains($contentType, 'mpegurl')) || str_ends_with($url, '.m3u8') || str_contains($url, 'master.txt');

            if ($isM3u8 && ! $range) {
                $body = $bodyStream->getContents();
                if (empty($body)) {
                    return response('', 502);
                }

                $wrapperOffsets = is_array($metadata['wrapper_offsets'] ?? null) ? $metadata['wrapper_offsets'] : [];
                $body = $this->decodePlaylist($body, $metadata['playlist_key'] ?? null);
                $body = $this->unwrapPayload($body, $wrapperOffsets['manifest'] ?? null, '#EXTM3U');
                if (! str_contains($body, '#EXTM3U')) {
                    return response('Invalid playlist response', 502);
                }

                $proxySegmentUrl = route('proxy.segment', ['sourceId' => $source->id]);
                $body = $this->rewriteM3u8Urls($body, $proxySegmentUrl, $url);
                $contentLength = null;

                $respHeaders = array_filter([
                    'Content-Type' => 'application/vnd.apple.mpegurl',
                    'Cache-Control' => 'public, max-age=3600',
                    'Access-Control-Allow-Origin' => '*',
                    'Accept-Ranges' => 'bytes',
                ]);

                return response($body, 200, $respHeaders);
            }

            if ($path && ($isHlsSource || $isM3u8)) {
                $body = $bodyStream->getContents();
                $wrapperOffsets = is_array($metadata['wrapper_offsets'] ?? null) ? $metadata['wrapper_offsets'] : [];
                $body = $this->unwrapPayload($body, $wrapperOffsets['segment'] ?? null, "\x47");
                if (! $this->isPlayableSegment($body, (bool) $request->boolean('encrypted'))) {
                    return response('Invalid segment payload', 502);
                }

                return $this->streamString($body, 200, [
                    'Content-Type' => 'video/MP2T',
                    'Content-Length' => (string) strlen($body),
                    'Cache-Control' => 'public, max-age=3600',
                    'Access-Control-Allow-Origin' => '*',
                ]);
            }

            $respHeaders = array_filter([
                'Content-Type' => $contentType ?: 'video/mp4',
                'Cache-Control' => 'public, max-age=3600',
                'Access-Control-Allow-Origin' => '*',
                'Accept-Ranges' => 'bytes',
            ]);
            if ($contentLength) {
                $respHeaders['Content-Length'] = $contentLength;
            }
            if ($contentRange) {
                $respHeaders['Content-Range'] = $contentRange;
            }

            $responseStatus = $psrResponse->getStatusCode();

            return response()->stream(function () use ($bodyStream) {
                while (! $bodyStream->eof()) {
                    echo $bodyStream->read(8192);
                    flush();
                }
                $bodyStream->close();
            }, $responseStatus, $respHeaders);
        } catch (\Exception $e) {
            return response('', 502);
        }
    }

    private function proxiedSegmentUrl(string $proxySegmentUrl, string $uri, bool $encrypted = false): string
    {
        if (str_contains($uri, '/proxy/segment/')) {
            return $uri;
        }

        $url = $proxySegmentUrl.'?path='.urlencode($uri);

        return $encrypted ? $url.'&encrypted=1' : $url;
    }

    private function rewriteM3u8Urls(string $body, string $proxySegmentUrl, string $originalUrl): string
    {
        $baseUrl = dirname($originalUrl);
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $encrypted = str_contains($body, '#EXT-X-KEY');

        $body = preg_replace_callback(
            '/^(?!#)(\S+)/m',
            function ($m) use ($proxySegmentUrl, $baseUrl, $encrypted) {
                $line = trim($m[1]);
                if ($line === '') {
                    return $m[0];
                }

                $path = $this->resolveSegmentUrl($baseUrl, $line);

                return $this->proxiedSegmentUrl($proxySegmentUrl, $path, $encrypted);
            },
            $body
        );

        $body = preg_replace_callback(
            '/\bURI="([^"]+)"/i',
            function ($m) use ($proxySegmentUrl, $baseUrl, $encrypted) {
                $path = $this->resolveSegmentUrl($baseUrl, $m[1]);

                return 'URI="'.$this->proxiedSegmentUrl($proxySegmentUrl, $path, $encrypted).'"';
            },
            $body
        );

        $body = preg_replace_callback(
            '/\bURI=([^\s,"\']+)/i',
            function ($m) use ($proxySegmentUrl, $baseUrl, $encrypted) {
                $path = $this->resolveSegmentUrl($baseUrl, $m[1]);

                return 'URI='.$this->proxiedSegmentUrl($proxySegmentUrl, $path, $encrypted);
            },
            $body
        );

        return $body;
    }

    private function cleanMonetagYmid(string $ymid): string
    {
        return preg_replace('/[^A-Za-z0-9_.-]/', '', $ymid) ?? '';
    }

    private function monetagRewardCacheKey(string $ymid): string
    {
        return 'monetag:reward:'.$ymid;
    }

    private function monetagTokenCacheKey(string $tokenId): string
    {
        return 'monetag:token:'.$tokenId;
    }

    private function validMonetagAdToken(?string $token): bool
    {
        if (! $token) {
            return false;
        }

        try {
            $payload = json_decode(Crypt::decryptString($token), true);
        } catch (Throwable $e) {
            return false;
        }

        if (! is_array($payload) || (string) ($payload['jti'] ?? '') === '') {
            return false;
        }

        $record = Cache::pull($this->monetagTokenCacheKey((string) $payload['jti']));

        return is_array($record)
            && (int) ($payload['u'] ?? 0) === (int) Auth::id()
            && (int) ($record['u'] ?? 0) === (int) Auth::id()
            && (int) ($payload['exp'] ?? 0) >= now()->timestamp
            && (int) ($record['exp'] ?? 0) >= now()->timestamp;
    }

    private function isValidSourceUrl(string $url): bool
    {
        if (! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
            return false;
        }

        if (preg_match('/\.(replace|replaceAll|toString|split|join|concat)\(/', $url)) {
            logger()->warning('Filtered out malformed source URL', ['url' => $url]);

            return false;
        }

        return (bool) filter_var($url, FILTER_VALIDATE_URL);
    }

    private function resolveSegmentUrl(string $baseUrl, string $path): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $this->normalizeUrlPath($path);
        }

        if (str_starts_with($path, '//')) {
            $scheme = parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https';

            return $this->normalizeUrlPath($scheme.':'.$path);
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

            return $this->normalizeUrlPath($origin.$path.$query);
        }

        return $this->normalizeUrlPath(rtrim($baseUrl, '/').'/'.ltrim($path, '/').$query);
    }

    private function sourceMetadata(EpisodeSource $source): array
    {
        $metadata = $source->metadata;

        return is_array($metadata) ? $metadata : [];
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

    private function decodePlaylist(string $body, mixed $playlistKey): string
    {
        if (str_contains($body, '#EXTM3U') || ! is_string($playlistKey) || $playlistKey === '') {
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

        $key = base64_decode($playlistKey, true);
        if ($key === false || $key === '') {
            $key = $playlistKey;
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

    private function isKeyRequest(string $path): bool
    {
        $pathOnly = parse_url($path, PHP_URL_PATH) ?: $path;
        $name = basename((string) $pathOnly);

        return preg_match('/^key(?:\.[^.]+)?$/i', $name) === 1
            || preg_match('/\.key$/i', $name) === 1;
    }

    private function isPlayableSegment(string $body, bool $encrypted = false): bool
    {
        if ($encrypted) {
            return strlen($body) >= 16 && strlen($body) % 16 === 0;
        }

        return $this->isTsPayload($body);
    }

    private function isTsPayload(string $body): bool
    {
        return strlen($body) >= 188
            && ord($body[0]) === 0x47
            && ord($body[188]) === 0x47;
    }

    private function streamString(string $body, int $status, array $headers)
    {
        return response()->stream(function () use ($body) {
            echo $body;
            flush();
        }, $status, $headers);
    }

    private function normalizeUrlPath(string $url): string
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

        $scheme = isset($parsed['scheme']) ? $parsed['scheme'].'://' : '';
        $host = (string) ($parsed['host'] ?? '');
        $port = isset($parsed['port']) ? ':'.$parsed['port'] : '';
        $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';
        $fragment = isset($parsed['fragment']) ? '#'.$parsed['fragment'] : '';

        return $scheme.$host.$port.'/'.implode('/', $segments).$query.$fragment;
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

        $scheme = isset($parsed['scheme']) ? $parsed['scheme'].'://' : '';
        $host = (string) ($parsed['host'] ?? '');
        $port = isset($parsed['port']) ? ':'.$parsed['port'] : '';
        $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';
        $fragment = isset($parsed['fragment']) ? '#'.$parsed['fragment'] : '';

        return $this->normalizeUrlPath($scheme.$host.$port.$parsed['path'].$query.$fragment);
    }

    public function proxySegment(Request $request, $sourceId)
    {
        @set_time_limit(60);

        $source = EpisodeSource::findOrFail($sourceId);
        $path = $request->query('path');
        if (! $path) {
            abort(400, 'Missing path parameter');
        }

        $metadata = $this->sourceMetadata($source);
        $baseUrl = dirname($source->url);
        $segmentUrl = $this->resolveSegmentUrl($baseUrl, $path);
        $encrypted = (bool) $request->boolean('encrypted');
        $keyRequested = $this->isKeyRequest((string) $path);
        $fetchUrls = ($encrypted || $keyRequested)
            ? [$segmentUrl]
            : array_values(array_unique([$this->normalizeSegmentUrl($segmentUrl), $segmentUrl]));

        $storedHeaders = $source->headers ?? [];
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
        $headers = array_merge($defaultHeaders, $storedHeaders);

        $selectedBody = null;
        $selectedContentType = null;
        $lastError = 'Segment fetch failed';

        try {
            $responses = Http::pool(function ($pool) use ($fetchUrls, $headers) {
                foreach ($fetchUrls as $index => $fetchUrl) {
                    $pool->as((string) $index)
                        ->withHeaders($headers)
                        ->connectTimeout(8)
                        ->timeout(20)
                        ->get($fetchUrl);
                }
            });

            foreach ($fetchUrls as $index => $fetchUrl) {
                $response = $responses[(string) $index] ?? null;
                if (! $response) {
                    continue;
                }

                try {
                    $candidate = $response->toPsrResponse();
                    $status = $candidate->getStatusCode();
                    if ($status < 200 || $status >= 300) {
                        $errorBody = $candidate->getBody()->getContents();
                        $candidate->getBody()->close();
                        if ($status === 403 && str_contains($errorBody, 'Invalid token')) {
                            $source->forceFill(['expires_at' => now()->subSecond()])->save();

                            return response('Source expired', 410, [
                                'X-AniMex-Source-Error' => 'source-expired',
                                'X-AniMex-Source-Id' => (string) $source->id,
                            ]);
                        }
                        $lastError = 'Segment fetch failed with status '.$status;

                        continue;
                    }

                    $candidateContentType = $candidate->getHeaderLine('Content-Type');
                    $body = $candidate->getBody()->getContents();
                    $candidate->getBody()->close();

                    if ($body === '') {
                        $lastError = 'Empty segment response';

                        continue;
                    }

                    if (strlen($body) > self::MAX_PROXY_BODY_BYTES) {
                        return response('Segment too large for source '.$source->id, 413, [
                            'X-AniMex-Proxy-Error' => 'segment-too-large',
                            'X-AniMex-Source-Id' => (string) $source->id,
                            'X-AniMex-Source-Quality' => (string) ($source->quality ?? ''),
                        ]);
                    }

                    if ($keyRequested) {
                        $selectedBody = $body;
                        $selectedContentType = 'application/octet-stream';

                        break;
                    }

                    $candidateIsM3u8 = str_contains($candidateContentType, 'mpegurl')
                        || str_ends_with($fetchUrl, '.m3u8')
                        || str_contains($fetchUrl, 'master.txt');

                    if ($candidateIsM3u8) {
                        $wrapperOffsets = is_array($metadata['wrapper_offsets'] ?? null) ? $metadata['wrapper_offsets'] : [];
                        $body = $this->decodePlaylist($body, $metadata['playlist_key'] ?? null);
                        $body = $this->unwrapPayload($body, $wrapperOffsets['manifest'] ?? null, '#EXTM3U');
                        if (! str_contains($body, '#EXTM3U')) {
                            $lastError = 'Invalid playlist response';

                            continue;
                        }

                        $selectedBody = $body;
                        $selectedContentType = 'application/vnd.apple.mpegurl';

                        break;
                    }

                    $wrapperOffsets = is_array($metadata['wrapper_offsets'] ?? null) ? $metadata['wrapper_offsets'] : [];
                    $body = $this->unwrapPayload($body, $wrapperOffsets['segment'] ?? null, "\x47");
                    if (! $this->isPlayableSegment($body, $encrypted)) {
                        $lastError = 'Invalid segment payload';

                        continue;
                    }

                    $selectedBody = $body;
                    $selectedContentType = 'video/MP2T';

                    break;
                } catch (Throwable $e) {
                    $lastError = 'Segment fetch error: '.$e->getMessage();
                }
            }
        } catch (Throwable $e) {
            $lastError = 'Segment fetch error: '.$e->getMessage();
        }

        if ($selectedBody === null) {
            return response($lastError, 502);
        }

        if ($selectedContentType === 'application/octet-stream') {
            return $this->streamString($selectedBody, 200, [
                'Content-Type' => 'application/octet-stream',
                'Content-Length' => (string) strlen($selectedBody),
                'Cache-Control' => 'public, max-age=3600',
                'Access-Control-Allow-Origin' => '*',
            ]);
        }

        if ($selectedContentType === 'application/vnd.apple.mpegurl') {
            $proxySegmentUrl = route('proxy.segment', ['sourceId' => $source->id]);
            $body = $this->rewriteM3u8UrlsForSubPlaylist($selectedBody, $proxySegmentUrl, $path, $baseUrl);

            return response($body, 200, [
                'Content-Type' => 'application/vnd.apple.mpegurl',
                'Access-Control-Allow-Origin' => '*',
                'Cache-Control' => 'public, max-age=3600',
            ]);
        }

        return $this->streamString($selectedBody, 200, [
            'Content-Type' => 'video/MP2T',
            'Content-Length' => (string) strlen($selectedBody),
            'Cache-Control' => 'public, max-age=3600',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    private function rewriteM3u8UrlsForSubPlaylist(string $body, string $proxySegmentUrl, string $currentPath, string $baseUrl): string
    {
        $pathDir = dirname($currentPath);
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $encrypted = str_contains($body, '#EXT-X-KEY');

        $resolveRelative = function (string $uri) use ($pathDir, $baseUrl): string {
            if (str_starts_with($uri, 'http://') || str_starts_with($uri, 'https://')) {
                return $uri;
            }

            if (str_starts_with($uri, '//')) {
                $scheme = parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https';

                return $scheme.':'.$uri;
            }

            if (str_starts_with($uri, '/')) {
                $parsed = parse_url($baseUrl);
                $origin = ($parsed['scheme'] ?? 'https').'://'.($parsed['host'] ?? '');

                return $origin.$uri;
            }

            $prefix = ($pathDir && $pathDir !== '.' && $pathDir !== '/') ? $pathDir.'/' : '';

            return $prefix.ltrim($uri, './');
        };

        $body = preg_replace_callback(
            '/^(?!#)(\S+)/m',
            function ($m) use ($proxySegmentUrl, $resolveRelative, $encrypted) {
                $line = trim($m[1]);
                if ($line === '') {
                    return $m[0];
                }

                return $this->proxiedSegmentUrl($proxySegmentUrl, $resolveRelative($line), $encrypted);
            },
            $body
        );

        $body = preg_replace_callback(
            '/\bURI="([^"]+)"/i',
            function ($m) use ($proxySegmentUrl, $resolveRelative, $encrypted) {
                return 'URI="'.$this->proxiedSegmentUrl($proxySegmentUrl, $resolveRelative($m[1]), $encrypted).'"';
            },
            $body
        );

        $body = preg_replace_callback(
            '/\bURI=([^\s,"\']+)/i',
            function ($m) use ($proxySegmentUrl, $resolveRelative, $encrypted) {
                return 'URI='.$this->proxiedSegmentUrl($proxySegmentUrl, $resolveRelative($m[1]), $encrypted);
            },
            $body
        );

        return $body;
    }

    public function proxySubtitle(Request $request)
    {
        $url = $request->query('url');
        if (! $url || ! filter_var($url, FILTER_VALIDATE_URL)) {
            abort(400, 'Invalid subtitle URL');
        }

        try {
            $referer = null;
            $source = EpisodeSource::find($request->query('source'));
            if ($source && is_array($source->headers)) {
                $referer = $source->headers['Referer'] ?? $source->headers['referer'] ?? null;
            }

            if (! $referer) {
                $referer = $request->headers->get('referer') ?: null;
            }

            if (! $referer) {
                $parsed = parse_url($url);
                $referer = ($parsed['scheme'] ?? 'https').'://'.($parsed['host'] ?? '').'/';
            }

            $headers = [
                'Referer' => $referer,
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            ];

            $resp = Http::withHeaders($headers)
                ->timeout(30)
                ->get($url);

            if (! $resp->successful()) {
                return response('Failed to fetch subtitle', 502);
            }

            $content = $resp->body();
            $extension = strtolower((string) pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

            if ($extension === 'ass' || str_starts_with(ltrim($content), '[Script Info]')) {
                $content = $this->assToVtt($content);
            } elseif ($extension === 'srt' || preg_match('/^\d+\R\d{2}:\d{2}:\d{2}/', ltrim($content))) {
                $content = $this->srtToVtt($content);
            }

            $content = $this->limitVtt($content);
            $content = $this->limitVttCueLines($content);

            return response($content, 200, [
                'Content-Type' => 'text/vtt; charset=utf-8',
                'Content-Length' => strlen($content),
                'Cache-Control' => 'public, max-age=86400',
                'Access-Control-Allow-Origin' => '*',
            ]);
        } catch (Throwable $e) {
            return response('Subtitle proxy error', 502);
        }
    }

    private function assToVtt(string $content): string
    {
        $lines = preg_split('/\R/u', $content) ?: [];
        $vtt = ['WEBVTT'];

        foreach ($lines as $line) {
            if (! str_starts_with($line, 'Dialogue:')) {
                continue;
            }

            $parts = explode(',', $line, 10);
            if (count($parts) < 10) {
                continue;
            }

            $text = preg_replace('/\{[^}]*\}/u', '', $parts[9]) ?? '';
            $text = str_replace(['\\N', '\\n', '\\h'], ["\n", "\n", ' '], $text);
            $text = trim($text);
            if ($text === '') {
                continue;
            }

            $vtt[] = $this->assTimestamp($parts[1]).' --> '.$this->assTimestamp($parts[2]);
            $vtt[] = $text;
            $vtt[] = '';
        }

        return implode("\n", $vtt)."\n";
    }

    private function assTimestamp(string $value): string
    {
        $parts = explode(':', trim($value));
        if (count($parts) !== 3) {
            return '00:00:00.000';
        }

        $seconds = explode('.', $parts[2]);
        $fraction = $seconds[1] ?? '0';
        $milliseconds = strlen($fraction) >= 3
            ? (int) substr($fraction, 0, 3)
            : min(999, (int) $fraction * 10);

        return sprintf(
            '%02d:%02d:%02d.%03d',
            min(99, max(0, (int) $parts[0])),
            min(59, max(0, (int) $parts[1])),
            min(59, max(0, (int) ($seconds[0] ?? 0))),
            $milliseconds
        );
    }

    private function srtToVtt(string $content): string
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $content = preg_replace('/\R/', "\n", $content) ?? $content;
        $content = preg_replace('/\n\d+\n(?=\d{2}:\d{2}:\d{2})/', "\n", $content) ?? $content;
        $content = preg_replace('/(\d{2}:\d{2}:\d{2}),(\d{3})/', '$1.$2', $content) ?? $content;

        return "WEBVTT\n\n".ltrim($content);
    }

    private function limitVtt(string $content, int $limit = 4000000): string
    {
        if (strlen($content) <= $limit) {
            return $content;
        }

        $cut = strrpos(substr($content, 0, $limit), "\n\n");
        if ($cut === false) {
            $cut = $limit;
        }

        return rtrim(substr($content, 0, $cut))."\n\n";
    }

    private function limitVttCueLines(string $content, int $maxLines = 3): string
    {
        if ($maxLines < 1) {
            return $content;
        }

        $normalized = preg_replace('/\R/u', "\n", $content) ?? $content;
        $blocks = preg_split("/\n\n+/", $normalized) ?: [];
        $output = [];

        foreach ($blocks as $index => $block) {
            $block = trim($block, "\n");
            if ($block === '') {
                continue;
            }

            if ($index === 0 && preg_match('/^WEBVTT(?:\s|$)/u', $block)) {
                $output[] = $block;
                continue;
            }

            if (preg_match('/^(NOTE|STYLE|REGION)(?:\s|$)/u', $block)) {
                $output[] = $block;
                continue;
            }

            $lines = explode("\n", $block);
            $timingIndex = null;
            foreach ($lines as $lineIndex => $line) {
                if (str_contains($line, '-->')) {
                    $timingIndex = $lineIndex;
                    break;
                }
            }

            if ($timingIndex === null) {
                $output[] = $block;
                continue;
            }

            $prefix = array_slice($lines, 0, $timingIndex + 1);
            $cueLines = array_values(array_filter(
                array_slice($lines, $timingIndex + 1),
                static fn (string $line): bool => trim($line) !== ''
            ));

            if (count($cueLines) > $maxLines) {
                $lastTwo = array_slice($cueLines, -2);
                $firstMerged = trim(preg_replace('/\s+/u', ' ', implode(' ', array_slice($cueLines, 0, -2))) ?? '');
                $cueLines = array_values(array_filter([$firstMerged, ...$lastTwo], static fn (string $line): bool => trim($line) !== ''));
            }

            $output[] = implode("\n", array_merge($prefix, $cueLines));
        }

        return implode("\n\n", $output)."\n";
    }

    public function serveSubtitle(string $filename)
    {
        $path = storage_path("app/public/subtitles/{$filename}");

        if (! file_exists($path)) {
            abort(404);
        }

        $content = file_get_contents($path) ?: '';
        if (str_ends_with($filename, '.vtt')) {
            $content = $this->limitVttCueLines($content);
        }
        $mime = str_ends_with($filename, '.vtt') ? 'text/vtt' : 'text/plain; charset=utf-8';

        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Length' => strlen($content),
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private function safeLog(string $level, string $message, array $context = []): void
    {
        try {
            Log::log($level, $message, $context);
        } catch (Throwable $e) {
            return;
        }
    }
}
