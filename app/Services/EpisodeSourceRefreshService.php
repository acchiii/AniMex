<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\Episode;
use App\Models\EpisodeSource;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class EpisodeSourceRefreshService
{
    private const REFRESH_LOCK_SECONDS = 60;

    public function refreshIfStale(Anime $anime, Episode $episode): bool
    {
        if (! $anime->anilist_id) {
            return false;
        }

        $stale = $episode->sources()
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '<=', now());
            })
            ->exists();

        if (! $stale) {
            return false;
        }

        $lock = Cache::lock("sources:refresh:{$episode->id}", self::REFRESH_LOCK_SECONDS);
        if (! $lock->get()) {
            return false;
        }

        try {
            $result = app(AnilistVideoSourceService::class)->fetchEpisodeSources(
                (int) $anime->anilist_id,
                (int) $episode->number,
                $anime->title_english ?: $anime->title
            );

            if (! empty($result['error']) || empty($result['sources'])) {
                return false;
            }

            app(EpisodeSourceStoreService::class)->store($episode, $result, true);

            return true;
        } catch (Throwable $e) {
            Log::warning('Episode source refresh failed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        } finally {
            try {
                $lock->release();
            } catch (Throwable $e) {
                Log::warning('Source refresh lock release failed', ['error' => $e->getMessage()]);
            }
        }
    }

    public function refreshExpiredSource(Anime $anime, Episode $episode, int $sourceId): bool
    {
        if (! $anime->anilist_id) {
            return false;
        }

        $exists = EpisodeSource::where('id', $sourceId)
            ->where('episode_id', $episode->id)
            ->exists();
        if (! $exists) {
            return false;
        }

        $lock = Cache::lock("sources:refresh-expired:{$sourceId}", self::REFRESH_LOCK_SECONDS);
        if (! $lock->get()) {
            return false;
        }

        try {
            $result = app(AnilistVideoSourceService::class)->fetchEpisodeSources(
                (int) $anime->anilist_id,
                (int) $episode->number,
                $anime->title_english ?: $anime->title,
                true
            );

            if (! empty($result['error']) || empty($result['sources'])) {
                return false;
            }

            return app(EpisodeSourceStoreService::class)->replaceExpired($episode, $result, $sourceId) > 0;
        } catch (Throwable $e) {
            Log::warning('Expired episode source refresh failed', [
                'anime_id' => $anime->id,
                'episode_id' => $episode->id,
                'source_id' => $sourceId,
                'error' => $e->getMessage(),
            ]);

            return false;
        } finally {
            try {
                $lock->release();
            } catch (Throwable $e) {
                Log::warning('Expired source refresh lock release failed', ['error' => $e->getMessage()]);
            }
        }
    }
}
