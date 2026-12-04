<?php

namespace App\Console\Commands;

use App\Models\Anime;
use App\Services\AnilistVideoSourceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class CheckNewEpisodes extends Command
{
    protected $signature = 'animex:check-new-episodes
        {--limit=50 : Maximum number of ongoing anime to check}
        {--anime= : Check only a specific anime ID}
        {--dry-run : Show what would be added without writing}';

    protected $description = 'Check ongoing anime for newly released episodes and create missing episode rows';

    public function handle(AnilistVideoSourceService $service): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $animeId = (int) $this->option('anime');
        $dryRun = (bool) $this->option('dry-run');

        $query = Anime::query()
            ->where('status', 'ongoing')
            ->whereNotNull('anilist_id')
            ->where('anilist_id', '>', 0)
            ->orderByDesc('updated_at');

        if ($animeId > 0) {
            $query->where('id', $animeId);
        }

        $animes = $query->limit($limit)->get();
        if ($animes->isEmpty()) {
            $this->info('No ongoing anime with AniList IDs to check.');

            return self::SUCCESS;
        }

        $checked = 0;
        $createdTotal = 0;
        $errors = 0;

        foreach ($animes as $anime) {
            $checked++;
            $lockKey = 'cron:new-episodes:'.$anime->id;

            $lock = null;
            try {
                $lock = Cache::lock($lockKey, 300);
                if (! $lock->get()) {
                    $this->line("Skip {$anime->title}: already being checked.");
                    continue;
                }
            } catch (\Throwable $e) {
                $lock = null;
            }

            try {
                $result = $service->fetchEpisodeList((int) $anime->anilist_id, $anime->title);
                if (! empty($result['error'])) {
                    $errors++;
                    $this->warn("{$anime->title}: {$result['error']}");
                    continue;
                }

                $episodes = is_array($result['episodes'] ?? null) ? $result['episodes'] : [];
                $created = 0;
                foreach ($episodes as $ep) {
                    $number = (int) ($ep['number'] ?? 0);
                    if ($number <= 0) {
                        continue;
                    }

                    $exists = $anime->episodes()->withTrashed()->where('number', $number)->exists();
                    if ($exists) {
                        continue;
                    }

                    $payload = [
                        'title' => $ep['title'] ?? null,
                        'synopsis' => $ep['description'] ?? null,
                        'thumbnail' => $ep['image'] ?? null,
                        'number' => $number,
                        'aired_at' => ! empty($ep['releaseDate']) ? substr((string) $ep['releaseDate'], 0, 10) : null,
                        'is_filler' => false,
                        'is_recap' => false,
                    ];

                    if ($dryRun) {
                        $created++;
                        $this->line("[dry-run] {$anime->title}: would add episode {$number}");
                        continue;
                    }

                    $anime->episodes()->create($payload);
                    $created++;
                }

                if ($created > 0) {
                    $createdTotal += $created;
                    $this->info("{$anime->title}: added {$created} new episode(s)." . ($dryRun ? ' (dry-run)' : ''));
                    if (! $dryRun) {
                        Cache::forget("anime_{$anime->id}_episodes_list");
                        Cache::forget("anime_{$anime->slug}");
                    }
                } else {
                    $this->line("{$anime->title}: no new episodes.");
                }
            } catch (\Throwable $e) {
                $errors++;
                Log::warning('Auto episode check failed', ['anime_id' => $anime->id, 'error' => $e->getMessage()]);
                $this->warn("{$anime->title}: {$e->getMessage()}");
            } finally {
                if ($lock) {
                    try { $lock->release(); } catch (\Throwable $e) {}
                }
            }
        }

        $this->info("Checked {$checked} anime(s), added {$createdTotal} episode(s), errors {$errors}.");

        return self::SUCCESS;
    }
}
