<?php

use App\Http\Controllers\AnimeController;
use App\Http\Controllers\Admin\AdminAniAPIController;
use App\Http\Controllers\Admin\AdminAnimeController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminJikanController;
use App\Http\Controllers\Admin\AdminLoginController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InternalCronController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::view('/terms', 'pages.terms')->name('terms');
Route::view('/privacy', 'pages.privacy')->name('privacy');

Route::get('/sitemap.xml', function () {
    $base = rtrim(config('app.url'), '/');
    $urls = collect([
        ['loc' => $base.'/', 'lastmod' => now()->toAtomString()],
        ['loc' => $base.'/anime', 'lastmod' => now()->toAtomString()],
        ['loc' => $base.'/popular', 'lastmod' => now()->toAtomString()],
        ['loc' => $base.'/schedule', 'lastmod' => now()->toAtomString()],
        ['loc' => $base.'/recent', 'lastmod' => now()->toAtomString()],
        ['loc' => $base.'/terms', 'lastmod' => now()->toAtomString()],
        ['loc' => $base.'/privacy', 'lastmod' => now()->toAtomString()],
    ]);

    \App\Models\Anime::query()->select(['slug', 'updated_at'])->orderBy('id')->chunk(500, function ($items) use ($urls, $base) {
        foreach ($items as $item) {
            $urls->push([
                'loc' => $base.'/anime/'.$item->slug,
                'lastmod' => optional($item->updated_at)->toAtomString(),
            ]);
        }
    });
    \App\Models\Genre::query()->select(['slug', 'updated_at'])->orderBy('id')->chunk(200, function ($items) use ($urls, $base) {
        foreach ($items as $item) {
            $urls->push([
                'loc' => $base.'/genre/'.$item->slug,
                'lastmod' => optional($item->updated_at)->toAtomString(),
            ]);
        }
    });
    \App\Models\Studio::query()->select(['slug', 'updated_at'])->orderBy('id')->chunk(200, function ($items) use ($urls, $base) {
        foreach ($items as $item) {
            $urls->push([
                'loc' => $base.'/studio/'.$item->slug,
                'lastmod' => optional($item->updated_at)->toAtomString(),
            ]);
        }
    });

    $xml = '<?xml version="1.0" encoding="UTF-8"?>';
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach ($urls as $url) {
        $xml .= '<url>';
        $xml .= '<loc>'.e($url['loc']).'</loc>';
        if (! empty($url['lastmod'])) {
            $xml .= '<lastmod>'.$url['lastmod'].'</lastmod>';
        }
        $xml .= '</url>';
    }
    $xml .= '</urlset>';

    return response($xml, 200)->header('Content-Type', 'application/xml');
});

Route::get('/health/db', function () {
    $redact = fn (string $message): string => preg_replace(
        '/(password|passwd|pwd|secret|token)=[^&\s]+/i',
        '$1=[redacted]',
        $message
    );

    $dbError = null;
    $cacheError = null;

    try {
        DB::select('select 1');
    } catch (Throwable $e) {
        report($e);
        $dbError = [
            'type' => class_basename($e),
            'message' => $redact($e->getMessage()),
        ];
    }

    if ($dbError === null) {
        try {
            $key = 'health:check:'.uniqid();
            Cache::put($key, 'ok', 10);
            if (Cache::get($key) !== 'ok') {
                throw new RuntimeException('Cache write/read verification failed');
            }
        } catch (Throwable $e) {
            report($e);
            $cacheError = [
                'type' => class_basename($e),
                'message' => $redact($e->getMessage()),
            ];
        }
    } else {
        $cacheError = [
            'type' => 'Skipped',
            'message' => 'Cache check skipped because the database connection failed.',
        ];
    }

    return response()->json([
        'connection' => config('database.default'),
        'database' => $dbError === null ? 'ok' : 'failed',
        'database_error' => $dbError,
        'cache' => $cacheError === null ? 'ok' : 'failed',
        'cache_error' => $cacheError,
    ], ($dbError === null && $cacheError === null) ? 200 : 500);
})->name('health.db');

// Anime Routes
Route::get('/anime', [AnimeController::class, 'index'])->name('anime.index');
Route::get('/anime/{slug}', [AnimeController::class, 'show'])->name('anime.show');
Route::get('/anime/{slug}/watch/{episodeNumber}', [AnimeController::class, 'stream'])->name('anime.stream');

Route::get('/internal/cron/check-new-episodes', [InternalCronController::class, 'checkNewEpisodes'])->name('internal.cron.check-new-episodes');

// Browse Routes
Route::get('/popular', [AnimeController::class, 'popular'])->name('anime.popular');
Route::get('/schedule', [AnimeController::class, 'schedule'])->name('anime.schedule');
Route::get('/genre/{slug}', [AnimeController::class, 'genre'])->name('anime.genre');
Route::get('/studio/{slug}', [AnimeController::class, 'studio'])->name('anime.studio');
Route::get('/recent', [AnimeController::class, 'recentlyAdded'])->name('anime.recent');

// Auth Routes
Route::get('/login', [LoginController::class, 'create'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
Route::get('/register', [RegisterController::class, 'create'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,1');

// Profile Routes
Route::middleware(['auth'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/favorites', [ProfileController::class, 'favorites'])->name('favorites.index');
    Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::post('/email/verification-notification', [ProfileController::class, 'resendVerification'])
        ->middleware('throttle:6,1')
        ->name('verification.resend');
});

// Admin Routes
Route::post('/admin/login', [AdminLoginController::class, 'login'])->name('admin.login.post');

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', function () {
        return redirect()->route('admin.dashboard');
    })->name('login');

    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

    Route::get('/anime', [AdminAnimeController::class, 'index'])->name('anime.index');
    Route::get('/anime/create', [AdminAnimeController::class, 'create'])->name('anime.create');
    Route::post('/anime', [AdminAnimeController::class, 'store'])->name('anime.store');
    Route::get('/anime/{anime}/edit', [AdminAnimeController::class, 'edit'])->name('anime.edit');
    Route::put('/anime/{anime}', [AdminAnimeController::class, 'update'])->name('anime.update');
    Route::delete('/anime/{anime}', [AdminAnimeController::class, 'destroy'])->name('anime.destroy');

    Route::get('/anime/{anime}/episodes', [AdminAnimeController::class, 'episodes'])->name('anime.episodes');
    Route::post('/anime/{anime}/episodes', [AdminAnimeController::class, 'storeEpisode'])->name('anime.episodes.store');
    Route::put('/anime/{anime}/episodes/{episode}', [AdminAnimeController::class, 'updateEpisode'])->name('anime.episodes.update');
    Route::delete('/anime/{anime}/episodes/{episode}', [AdminAnimeController::class, 'destroyEpisode'])->name('anime.episodes.destroy');

    Route::get('/import', [AdminJikanController::class, 'search'])->name('import.search');
    Route::post('/import/{malId}', [AdminJikanController::class, 'import'])->name('import.anime');

    Route::post('/anime/{anime}/episodes/{episode}/import-sources', [AdminAniAPIController::class, 'importEpisodeSources'])->name('anime.episodes.import-sources');
    Route::post('/anime/{anime}/import-all-sources', [AdminAniAPIController::class, 'importAllEpisodeSources'])->name('anime.import-all-sources');
    Route::post('/anime/{anime}/fetch-episode-list', [AdminAniAPIController::class, 'fetchEpisodeList'])->name('anime.fetch-episode-list');
    Route::post('/anime/{anime}/episodes/{episode}/sources', [AdminAnimeController::class, 'storeSource'])->name('anime.episodes.sources.store');
    Route::delete('/anime/{anime}/episodes/{episode}/sources/{source}', [AdminAnimeController::class, 'destroySource'])->name('anime.episodes.sources.destroy');
});

Route::get('/ads/monetag/postback', [AnimeController::class, 'monetagPostback'])->name('ads.monetag.postback');
Route::post('/ads/monetag/reward-token', [AnimeController::class, 'monetagRewardToken'])->middleware('auth')->name('ads.monetag.reward-token');

// API-like AJAX Routes
Route::get('/anime/{anime}/episodes/{episode}/sources', [AnimeController::class, 'sources'])->name('anime.sources');
Route::post('/anime/{anime}/episodes/{episode}/download', [AnimeController::class, 'downloadEpisode'])->middleware('auth')->name('anime.download');
Route::get('/anime/{anime}/episodes/{episode}/download/{download}', [AnimeController::class, 'downloadStatus'])->middleware('auth')->name('anime.download.status');
Route::post('/anime/sources/{source}/failed', [AnimeController::class, 'sourceFailed'])->name('anime.source.failed');
Route::post('/anime/{animeId}/favorite', [AnimeController::class, 'favorite'])->name('anime.favorite');
Route::post('/anime/{animeId}/comment', [AnimeController::class, 'postComment'])->name('anime.comment');
Route::get('/proxy/source/{source}/{path?}', [AnimeController::class, 'proxySource'])->where('path', '.*')->name('proxy.source');
Route::get('/proxy/segment/{sourceId}', [AnimeController::class, 'proxySegment'])->name('proxy.segment');
Route::post('/progress', [AnimeController::class, 'saveProgress'])->name('progress.save');
Route::get('/proxy/subtitle', [AnimeController::class, 'proxySubtitle'])->name('proxy.subtitle');
Route::get('/subtitles/{filename}', [AnimeController::class, 'serveSubtitle'])->name('subtitle.serve');
