<?php $__env->startSection('content'); ?>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <?php if(session('warning')): ?>
            <div class="mb-4 p-3 bg-yellow-900/50 border border-yellow-700 rounded-lg text-yellow-200 text-sm">
                <?php echo e(session('warning')); ?>

            </div>
        <?php endif; ?>
        <div class="aspect-video bg-black rounded-lg overflow-hidden mb-4 relative" id="player-container">
            <?php if($episode->sources->count()): ?>
                <?php
                    $subtitleSource = $episode->sources->first(fn($s) => !empty($s->headers));
                    $subtitleSourceId = $subtitleSource->id ?? $episode->sources->first()?->id;

                    $normalizeSubtitleLanguage = function ($language) {
                        $value = strtolower((string) $language);
                        if (str_starts_with($value, 'ja') || str_starts_with($value, 'jp')) {
                            return 'ja';
                        }
                        if (str_starts_with($value, 'en')) {
                            return 'en';
                        }

                        return null;
                    };

                    $visibleSubtitles = $episode->subtitles
                        ->map(function ($subtitle, $index) use ($normalizeSubtitleLanguage) {
                            $language = $normalizeSubtitleLanguage($subtitle->language);
                            $format = strtolower((string) pathinfo((string) parse_url($subtitle->file_path, PHP_URL_PATH), PATHINFO_EXTENSION));
                            $score = ($subtitle->is_default ? 1000 : 0)
                                + (! $subtitle->is_default && in_array($format, ['vtt', 'srt'], true) ? 50 : 0)
                                - (preg_match('/sign|song|ai|dubtitle/i', (string) $subtitle->label) ? 200 : 0);

                            return [
                                'language' => $language,
                                'label' => (string) $subtitle->label,
                                'file_path' => (string) $subtitle->file_path,
                                'is_default' => (bool) $subtitle->is_default,
                                'score' => $score,
                                'position' => $index,
                            ];
                        })
                        ->filter(fn($subtitle) => $subtitle['language'] !== null)
                        ->sort(fn($a, $b) => [$b['score'], $a['position']] <=> [$a['score'], $b['position']])
                        ->unique('language')
                        ->sortBy(fn($subtitle) => $subtitle['language'] === 'en' ? 0 : 1)
                        ->values();

                    $defaultSubtitleLanguage = $visibleSubtitles->firstWhere('is_default', true)['language']
                        ?? $visibleSubtitles->first()['language']
                        ?? null;
                ?>
                <video id="video-player" class="w-full h-full <?php if($episode->sources->first()->type === 'embed'): ?> hidden <?php endif; ?>"
                    controls preload="metadata">
                    <?php $__currentLoopData = $visibleSubtitles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sub): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php
                            $subParsed = parse_url($sub['file_path']);
                            $isExternal = $subParsed && isset($subParsed['host']) && $subParsed['host'] !== request()->getHost();
                            $subUrl = $isExternal
                                ? route('proxy.subtitle', array_filter([
                                    'url' => $sub['file_path'],
                                    'source' => $subtitleSourceId,
                                ]))
                                : $sub['file_path'];
                        ?>
                        <track kind="subtitles" src="<?php echo e($subUrl); ?>" srclang="<?php echo e($sub['language']); ?>" label="<?php echo e($sub['label']); ?>" <?php if($sub['language'] === $defaultSubtitleLanguage): ?> default <?php endif; ?>>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </video>
                <iframe id="embed-player" class="w-full h-full <?php if($episode->sources->first()->type !== 'embed'): ?> hidden <?php endif; ?>"
                    frameborder="0" allowfullscreen></iframe>
                <a id="embed-open-link" href="#" target="_blank" rel="noopener noreferrer"
                    class="hidden absolute bottom-3 right-3 px-3 py-1.5 bg-black/70 text-white text-xs rounded">Open in new tab</a>
                <div id="play-overlay"
                    class="absolute inset-0 flex items-center justify-center bg-black/60 cursor-pointer hidden"
                    onclick="playVideo()">
                    <svg class="w-20 h-20 text-white opacity-80 hover:opacity-100 transition" fill="currentColor"
                        viewBox="0 0 24 24">
                        <path d="M8 5v14l11-7z" />
                    </svg>
                </div>
                <div id="subtitle-hud"></div>
            <?php else: ?>
                <div class="w-full h-full flex items-center justify-center text-gray-500 dark:text-gray-400">
                    <div class="text-center" id="sources-status">
                        <?php if($sourcesPending): ?>
                            <div class="animate-spin rounded-full h-10 w-10 border-b-2 border-purple-500 mx-auto mb-3"></div>
                            <p>Finding video sources...</p>
                        <?php else: ?>
                            <svg class="w-16 h-16 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z">
                                </path></svg>
                            <p>No video sources available</p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

        </div>

        <?php if($bannerAd): ?>
        <div class="mb-4">
            <a href="<?php echo e($bannerAd->target_url); ?>" target="_blank" rel="sponsored noopener"
               class="group flex items-center gap-3 p-2.5 bg-gray-100 dark:bg-gray-800/80 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-800 transition-all border border-gray-200 dark:border-gray-700/50">
                <div class="flex-shrink-0 w-20 h-12 rounded overflow-hidden bg-gray-300 dark:bg-gray-700">
                    <img src="<?php echo e($bannerAd->image_url); ?>" alt="<?php echo e($bannerAd->title); ?>"
                         class="w-full h-full object-cover group-hover:scale-105 transition-transform" loading="lazy">
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-semibold text-gray-900 dark:text-white truncate"><?php echo e($bannerAd->title); ?></p>
                    <p class="text-[10px] text-gray-500 dark:text-gray-400 truncate">Sponsored</p>
                </div>
                <svg class="w-4 h-4 flex-shrink-0 text-gray-400 dark:text-gray-500 group-hover:text-gray-600 dark:group-hover:text-gray-300 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                </svg>
            </a>
        </div>
        <?php endif; ?>

        <div class="flex items-center justify-between mb-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white"><?php echo e($anime->title_english ?: $anime->title); ?>

                </h1>
                <p class="text-gray-600 dark:text-gray-400"><?php echo e(\App\Support\EpisodeTitle::label($episode->title, (int) $episode->number)); ?></p>
            </div>

            

            <div class="flex items-center gap-2">
                <?php if($prevEpisode): ?>
                    <a href="<?php echo e(route('anime.stream', ['slug' => $anime->slug, 'episodeNumber' => $prevEpisode->number])); ?>"
                        class="px-4 py-2 bg-gray-200 dark:bg-gray-800 hover:bg-gray-300 dark:hover:bg-gray-700 rounded-lg transition text-gray-900 dark:text-white">
                        ←
                    </a>
                <?php endif; ?>
                <?php if($nextEpisode): ?>
                    <a href="<?php echo e(route('anime.stream', ['slug' => $anime->slug, 'episodeNumber' => $nextEpisode->number])); ?>"
                        class="px-4 py-2 bg-gray-200 dark:bg-gray-800 hover:bg-gray-300 dark:hover:bg-gray-700 rounded-lg transition text-gray-900 dark:text-white">
                         →
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div id="source-selector-container" class="mb-4 <?php echo e($episode->sources->count() > 1 ? '' : 'hidden'); ?>">
            <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Video Source</h3>
            <div id="source-buttons" class="flex flex-wrap gap-2"></div>
        </div>

        <div class="mb-4 hidden" id="quality-section">
            <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Quality</h3>
            <div id="quality-selector" class="flex flex-wrap gap-2">
                <button onclick="setQuality(-1)" class="quality-btn px-3 py-1 bg-gray-200 dark:bg-gray-800 hover:bg-gray-300 dark:hover:bg-gray-700 rounded text-sm text-gray-700 dark:text-gray-300 ring-2 ring-purple-500" data-level="-1">Auto</button>
            </div>
        </div>

        <div class="mb-4 flex flex-wrap items-center gap-3">
            <button id="download-btn" onclick="startDownload()"
                class="px-4 py-2 bg-purple-600 hover:bg-purple-700 disabled:opacity-60 disabled:cursor-not-allowed text-white rounded-lg transition text-sm font-medium">
                Download episode
            </button>
            <span id="download-status" class="text-sm text-gray-600 dark:text-gray-400"></span>
        </div>

        <?php if($visibleSubtitles->count() > 0): ?>
            <div class="mb-4">
                <div class="flex items-center gap-2 mb-2">
                    <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300">Subtitles</h3>
                    <button id="sub-settings-btn" onclick="toggleSubSettings()" class="p-1 rounded hover:bg-gray-200 dark:hover:bg-gray-700 text-gray-500 dark:text-gray-400" title="Subtitle settings">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    </button>
                </div>
                <div class="flex flex-wrap gap-2 items-center" id="subtitle-buttons">
                    <button onclick="selectSubtitle(null)"
                        class="sub-btn sub-off px-3 py-1 rounded text-sm transition">Off</button>
                    <?php $__currentLoopData = $visibleSubtitles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $subtitle): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="flex items-center gap-1">
                            <button onclick="selectSubtitle('<?php echo e($subtitle['language']); ?>')"
                                class="sub-btn sub-<?php echo e($subtitle['language']); ?> px-3 py-1 rounded text-sm transition">
                                <?php echo e($subtitle['label']); ?>

                            </button>
                            <button onclick="downloadSubtitle('<?php echo e($subtitle['language']); ?>')"
                                class="p-1 rounded hover:bg-gray-200 dark:hover:bg-gray-700 text-gray-500 dark:text-gray-400" title="Download <?php echo e($subtitle['label']); ?> subtitles">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </button>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
                <div id="sub-settings-panel" class="hidden mt-2 p-3 bg-gray-100 dark:bg-gray-800 rounded-lg">
                    <div class="flex flex-wrap gap-4">
                        <div>
                            <label class="text-xs text-gray-600 dark:text-gray-400 block mb-1">Font Size</label>
                            <div class="flex gap-1">
                                <button onclick="setSubSize('sm')" class="sub-size-btn px-2 py-1 text-xs rounded bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300" data-size="sm">A</button>
                                <button onclick="setSubSize('md')" class="sub-size-btn px-2 py-1 text-sm rounded bg-gray-200 dark:bg-gray-700 ring-2 ring-purple-500 text-gray-700 dark:text-gray-300" data-size="md">A</button>
                                <button onclick="setSubSize('lg')" class="sub-size-btn px-2 py-1 text-base rounded bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300" data-size="lg">A</button>
                            </div>
                        </div>
                        <div>
                            <label class="text-xs text-gray-600 dark:text-gray-400 block mb-1">Background</label>
                            <div class="flex gap-1">
                                <button onclick="setSubBg('off')" class="sub-bg-btn px-2 py-1 text-xs rounded bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300" data-bg="off">Off</button>
                                <button onclick="setSubBg('semi')" class="sub-bg-btn px-2 py-1 text-xs rounded bg-gray-200 dark:bg-gray-700 ring-2 ring-purple-500 text-gray-700 dark:text-gray-300" data-bg="semi">Semi</button>
                                <button onclick="setSubBg('solid')" class="sub-bg-btn px-2 py-1 text-xs rounded bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300" data-bg="solid">Solid</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if($episodes->count() > 1): ?>
            <div class="mb-4 backdrop-opacity-15">
                <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Episodes</h3>
                <div class="grid grid-cols-4 sm:grid-cols-6 md:grid-cols-8 lg:grid-cols-10 gap-1.5 max-h-48 overflow-y-auto p-2 bg-gray-100 dark:bg-gray-800 rounded-lg">
                    <?php $__currentLoopData = $episodes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ep): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <a href="<?php echo e(route('anime.stream', ['slug' => $anime->slug, 'episodeNumber' => $ep->number])); ?>"
                            class="px-2 py-1.5 text-center text-xs rounded transition
                                <?php if($ep->id === $episode->id): ?>
                                    bg-purple-600 text-white ring-2 ring-purple-400
                                <?php else: ?>
                                    bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-300 dark:hover:bg-gray-600
                                <?php endif; ?>">
                            <?php echo e($ep->number); ?>

                        </a>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
        <?php endif; ?>

        
        
    </div>
<div id="sub-toast"></div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('styles'); ?>
<style>
    #subtitle-hud {
        position: absolute;
        bottom: 64px;
        left: 50%;
        transform: translateX(-50%);
        background: rgba(0,0,0,0.75);
        color: #fff;
        padding: 4px 12px;
        border-radius: 6px;
        font-size: 13px;
        pointer-events: none;
        z-index: 10;
        opacity: 0;
        transition: opacity 0.2s;
    }
    #subtitle-hud.show { opacity: 1; }
    #sub-toast {
        position: fixed;
        bottom: 80px;
        right: 24px;
        background: rgba(0,0,0,0.8);
        color: #fff;
        padding: 8px 16px;
        border-radius: 8px;
        font-size: 14px;
        z-index: 9999;
        opacity: 0;
        transition: opacity 0.3s;
        pointer-events: none;
    }
    #sub-toast.show { opacity: 1; }
    .sub-btn {
        background: rgb(229 231 235);
        color: rgb(55 65 81);
    }
    .dark .sub-btn {
        background: rgb(31 41 55);
        color: rgb(209 213 219);
    }
    .sub-btn:hover {
        background: rgb(209 213 219);
    }
    .dark .sub-btn:hover {
        background: rgb(55 65 81);
    }
    .sub-btn.active {
        box-shadow: 0 0 0 2px rgb(168 85 247);
    }
</style>
<?php $__env->stopPush(); ?>

<?php $__env->startPush('scripts'); ?>
    <script src="https://cdn.jsdelivr.net/npm/hls.js@1.5.20/dist/hls.min.js"></script>
    <?php
        $sourcesData = $episode->sources->map(fn($s) => [
            'id' => $s->id,
            'url' => $s->url,
            'type' => $s->type ?? 'mp4',
            'headers' => $s->headers ?? [],
                'provider' => $s->provider,
                'metadata' => $s->metadata ?? [],
                'quality' => $s->quality,
                'label' => $s->label ?: $s->quality,
            ])->values()->all();


        $proxySubtitleUrl = route('proxy.subtitle');
        $subtitlesData = $visibleSubtitles->map(fn($s) => [
            'language' => $s['language'],
            'label' => $s['label'],
            'file_path' => $s['file_path'],
            'is_default' => $s['is_default'],
            'proxy_path' => (function ($url) use ($proxySubtitleUrl, $subtitleSourceId) {
                $parsed = parse_url($url);
                return ($parsed && isset($parsed['host']) && $parsed['host'] !== request()->getHost())
                    ? $proxySubtitleUrl . '?' . http_build_query(array_filter([
                        'url' => $url,
                        'source' => $subtitleSourceId,
                    ]))
                    : $url;
            })($s['file_path']),
        ])->values()->all();
    ?>
    <script>
        const sources = <?php echo json_encode($sourcesData, 15, 512) ?>;
        const subtitles = <?php echo json_encode($subtitlesData, 15, 512) ?>;
        const sourcesPending = <?php echo json_encode($sourcesPending, 15, 512) ?>;
        const sourcesEndpoint = <?php echo json_encode(route('anime.sources', ['anime' => $anime->slug, 'episode' => $episode->id])) ?>;
        const downloadEndpoint = <?php echo json_encode(route('anime.download', ['anime' => $anime->slug, 'episode' => $episode->id])) ?>;
        const monetagRewardEndpoint = <?php echo json_encode(route('ads.monetag.reward-token'), 15, 512) ?>;
        const monetagSdkFunction = <?php echo json_encode((string) (config('ads.monetag.sdk_function') ?: ('show_'.config('ads.monetag.zone_id'))), 15, 512) ?>;
        const loginUrl = <?php echo json_encode(route('login'), 15, 512) ?>;
        const isLoggedIn = <?php echo json_encode(auth()->check(), 15, 512) ?>;
        const isPremium = <?php echo json_encode(auth()->check() && auth()->user()->isPremium(), 15, 512) ?>;
        const sourceFailureEndpoint = <?php echo json_encode(route('anime.source.failed', ['source' => 0]), 512) ?>;
        let sourcePolls = 0;
        let switchingSource = false;
        let sourceRefreshing = false;

        function pollSources() {
            if (!sourcesPending || sourcePolls >= 12) return;
            sourcePolls++;
            fetch(sourcesEndpoint, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    const statusEl = document.getElementById('sources-status');
                    if (data.status === 'ready') {
                        applySourcesPayload(data);
                        return;
                    }
                    if (data.status === 'error') {
                        if (statusEl) statusEl.textContent = data.error || 'No video sources available';
                        return;
                    }
                    setTimeout(pollSources, 2500);
                })
                .catch(function () { setTimeout(pollSources, 2500); });
        }

        const LANG_LABELS = { 'en': 'English', 'ja': '日本語' };
        const STORAGE_KEY_SUB = 'animex_sub_lang';
        const STORAGE_KEY_SIZE = 'animex_sub_size';
        const STORAGE_KEY_BG = 'animex_sub_bg';

        let hls = null;
        let hlsUsingProxy = false;
        let mp4UsingProxy = false;
        let mp4TriedProxy = false;
        let currentSourceIndex = -1;
        let userPaused = false;
        let suppressPauseEvent = false;
        let segmentRetryCount = 0;
        let mediaRecoveryCount = 0;
        let recoveryTimer = null;
        const player = document.getElementById('video-player');
        const embedPlayer = document.getElementById('embed-player');
        const embedOpenLink = document.getElementById('embed-open-link');
        const playOverlay = document.getElementById('play-overlay');

        player.addEventListener('play', function () {
            userPaused = false;
            suppressPauseEvent = false;
            playOverlay.classList.add('hidden');
        });
        player.addEventListener('playing', function () {
            userPaused = false;
            suppressPauseEvent = false;
            playOverlay.classList.add('hidden');
        });
        player.addEventListener('pause', function () {
            if (! suppressPauseEvent) {
                userPaused = true;
            }
        });

        let activeSubLang = null;
        let subtitleOffset = 0;
        let userSubChoice = false;
        let originalVttCache = {};

        function reportSourceFailure() {
            const src = sources[currentSourceIndex];
            if (!src || src.failureReported) return;
            src.failureReported = true;

            const endpoint = sourceFailureEndpoint.replace('/0', '/' + src.id);
            fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                credentials: 'same-origin',
                body: '{}'
            }).catch(function () {});
        }

        function showPlayOverlay() {
            if (! player.paused) {
                suppressPauseEvent = true;
                player.pause();
            }
            userPaused = true;
            playOverlay.classList.remove('hidden');
        }

        function autoplay() {
            if (userPaused) {
                showPlayOverlay();

                return;
            }

            player.play().catch(function () {
                showPlayOverlay();
            });
        }

        function isSegmentTooLarge(data) {
            const response = data && data.response;
            const headers = response && response.headers;
            const header = headers && (headers['x-animex-proxy-error'] || headers['X-AniMex-Proxy-Error']);
            const rawText = response && response.text;

            return Number(response && response.code) === 413
                || header === 'segment-too-large'
                || (typeof rawText === 'string' && rawText.includes('Segment too large'));
        }

        function isSourceExpired(data) {
            const response = data && data.response;
            const headers = response && response.headers;
            const header = headers && (headers['x-animex-source-error'] || headers['X-AniMex-Source-Error']);
            const rawText = response && response.text;

            return Number(response && response.code) === 410
                || header === 'source-expired'
                || (typeof rawText === 'string' && rawText.includes('Source expired'));
        }

        function expiredSourceId(data) {
            const response = data && data.response;
            const headers = response && response.headers;
            if (!headers) return 0;
            return Number(headers['x-animex-source-id'] || headers['X-AniMex-Source-Id'] || 0);
        }

        function renderSourceButtons() {
            const container = document.getElementById('source-selector-container');
            const box = document.getElementById('source-buttons');
            if (!container || !box) return;

            box.innerHTML = '';
            sources.forEach(function (source, index) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'source-btn px-3 py-1 bg-gray-200 dark:bg-gray-800 hover:bg-gray-300 dark:hover:bg-gray-700 rounded text-sm text-gray-700 dark:text-gray-300';
                btn.dataset.index = String(index);
                btn.textContent = source.label || source.quality || ('Source ' + (index + 1));
                btn.onclick = function () { changeSource(index); };
                if (index === currentSourceIndex) btn.classList.add('ring-2', 'ring-purple-500');
                box.appendChild(btn);
            });
            container.classList.toggle('hidden', sources.length <= 1);
        }

        function applySourcesPayload(data) {
            const activeSource = sources[currentSourceIndex] || null;
            const nextSources = Array.isArray(data.sources) ? data.sources : [];
            const nextSubtitles = Array.isArray(data.subtitles) ? data.subtitles : [];

            sources.splice(0, sources.length, ...nextSources);
            subtitles.splice(0, subtitles.length, ...nextSubtitles);
            originalVttCache = {};
            renderSourceButtons();

            const statusEl = document.getElementById('sources-status');
            if (statusEl) statusEl.textContent = 'Sources refreshed';

            if (sources.length === 0) {
                sourceRefreshing = false;
                return;
            }

            let nextIndex = 0;
            if (activeSource) {
                let found = sources.findIndex(function (source) {
                    return source.provider === activeSource.provider && source.quality === activeSource.quality;
                });
                if (found < 0) {
                    found = sources.findIndex(function (source) { return source.quality === activeSource.quality; });
                }
                if (found >= 0) nextIndex = found;
            }
            sourceRefreshing = false;
            changeSource(nextIndex);
        }

        function refreshSourcesAndReload(reason, expiredId) {
            if (sourceRefreshing) return;
            sourceRefreshing = true;
            console.warn('Source expired, refreshing:', reason);
            const endpoint = expiredId > 0 ? sourcesEndpoint + '?expired=' + expiredId : sourcesEndpoint;
            fetch(endpoint, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (data.status === 'ready') {
                        applySourcesPayload(data);
                        return;
                    }
                    sourceRefreshing = false;
                })
                .catch(function () { sourceRefreshing = false; });
        }

        function dropToPlayableLevel(reason) {
            if (! hls || ! hls.levels || hls.levels.length < 2) {
                switchToNextSource(reason);
                return;
            }

            let lowestIndex = 0;
            let lowestScore = Number.POSITIVE_INFINITY;
            hls.levels.forEach(function (level, index) {
                const score = Number(level.height || 0) || Number(level.bitrate || 0) || index;
                if (score < lowestScore) {
                    lowestScore = score;
                    lowestIndex = index;
                }
            });

            if (hls.currentLevel === lowestIndex && hls.autoLevelEnabled === false) {
                switchToNextSource(reason);
                return;
            }

            console.warn('Dropping to lowest quality:', reason, lowestIndex);
            setQuality(lowestIndex);
            segmentRetryCount = 0;
            mediaRecoveryCount = 0;
            clearTimeout(recoveryTimer);
            recoveryTimer = null;

            if (! player.paused) {
                userPaused = false;
                playOverlay.classList.add('hidden');
                hls.startLoad();
            }
        }

        function recoverMedia(reason) {
            if (! hls) {
                switchToNextSource(reason);
                return;
            }

            if (mediaRecoveryCount >= 2) {
                dropToPlayableLevel(reason);
                return;
            }

            mediaRecoveryCount++;
            try {
                hls.recoverMediaError();
            } catch (e) {
                dropToPlayableLevel(reason);
            }
        }

        function retrySegment(reason) {
            segmentRetryCount++;
            if (segmentRetryCount > 3) {
                dropToPlayableLevel(reason);

                return;
            }

            clearTimeout(recoveryTimer);
            recoveryTimer = setTimeout(function () {
                if (hls && ! userPaused) {
                    hls.startLoad();
                }
            }, 300 * segmentRetryCount);
        }

        function switchToNextSource(reason) {
            if (switchingSource) return;
            switchingSource = true;
            reportSourceFailure();
            console.warn('Source failed, switching:', reason);
            const nextIndex = currentSourceIndex + 1;

            if (nextIndex >= sources.length) {
                switchingSource = false;
                showPlayOverlay();
                refreshSourcesAndReload(reason);
                return;
            }

            setTimeout(function () {
                switchingSource = false;
                changeSource(nextIndex);
            }, 50);
        }

        function playVideo() {
            userPaused = false;
            playOverlay.classList.add('hidden');
            if (hls) { hls.startLoad(); }
            player.play().catch(function (e) {
                console.warn('playVideo failed:', e);
                showPlayOverlay();
            });
        }

        function loadSource(index) {
            const src = sources[index];
            if (!src) return;

            currentSourceIndex = index;
            suppressPauseEvent = true;
            setTimeout(function () { suppressPauseEvent = false; }, 150);
            clearTimeout(recoveryTimer);
            recoveryTimer = null;
            segmentRetryCount = 0;
            mediaRecoveryCount = 0;
            if (hls) { hls.destroy(); hls = null; }
            hlsUsingProxy = false;
            mp4UsingProxy = false;
            mp4TriedProxy = false;
            player.onerror = null;

            player.classList.add('hidden');
            embedPlayer.classList.add('hidden');
            player.removeAttribute('src');
            embedPlayer.src = '';

            if (src.type === 'embed') {
                embedPlayer.src = src.url;
                embedPlayer.classList.remove('hidden');
                embedOpenLink.href = src.url;
                embedOpenLink.classList.remove('hidden');
                document.getElementById('quality-section')?.classList.add('hidden');
                return;
            }

            embedOpenLink.classList.add('hidden');
            player.classList.remove('hidden');

            const proxyUrl = <?php echo json_encode(route('proxy.source', ['source' => 0]), 512) ?>.replace('/0', '/' + src.id);
            const isHls = src.type === 'hls' || String(src.url).match(/\.m3u8/i);

            if (isHls && Hls.isSupported()) {
                const metadata = src.metadata || {};
                const wrapperOffsets = metadata.wrapper_offsets || {};
                const needsProxy = Object.keys(src.headers || {}).length > 0
                    || !!metadata.playlist_key
                    || !!metadata.wrapped_format
                    || Object.keys(wrapperOffsets).length > 0;
                hls = new Hls({
                    xhrSetup: function (xhr) {
                        if (hlsUsingProxy) return;
                        for (const [key, val] of Object.entries(src.headers || {})) {
                            try { xhr.setRequestHeader(key, val); } catch (e) { }
                        }
                    },
                    maxBufferLength: 60,
                    maxMaxBufferLength: 300,
                    maxBufferSize: 100 * 1000 * 1000,
                    maxBufferHole: 2,
                    abrEwmaDefaultEstimate: 1000000,
                    abrEwmaFastVoD: 4.0,
                    abrEwmaSlowVoD: 12.0,
                    lowLatencyMode: false,
                    capLevelToPlayerSize: true,
                    backBufferLength: 60,
                    startLevel: 0,
                    manifestLoadPolicy: {
                        default: {
                            maxTimeToFirstByteMs: 20000,
                            maxLoadTimeMs: 45000,
                            timeoutRetry: { maxNumRetry: 1, retryDelayMs: 0, maxRetryDelayMs: 0 },
                            errorRetry: { maxNumRetry: 1, retryDelayMs: 500, maxRetryDelayMs: 2000 },
                        },
                    },
                    playlistLoadPolicy: {
                        default: {
                            maxTimeToFirstByteMs: 20000,
                            maxLoadTimeMs: 60000,
                            timeoutRetry: { maxNumRetry: 1, retryDelayMs: 0, maxRetryDelayMs: 0 },
                            errorRetry: { maxNumRetry: 2, retryDelayMs: 500, maxRetryDelayMs: 2000 },
                        },
                    },
                    fragLoadPolicy: {
                        default: {
                            maxTimeToFirstByteMs: 30000,
                            maxLoadTimeMs: 90000,
                            timeoutRetry: { maxNumRetry: 2, retryDelayMs: 500, maxRetryDelayMs: 2000 },
                            errorRetry: { maxNumRetry: 2, retryDelayMs: 500, maxRetryDelayMs: 2000 },
                        },
                    },
                });
                hlsUsingProxy = needsProxy;
                hls.loadSource(needsProxy ? proxyUrl : src.url);
                hls.attachMedia(player);
                hls.on(Hls.Events.MANIFEST_PARSED, function () {
                    buildQualitySelector();
                    rebuildTracks();
                    autoplay();
                });
                hls.on(Hls.Events.FRAG_LOADED, function () {
                    segmentRetryCount = 0;
                    mediaRecoveryCount = 0;
                });
                hls.on(Hls.Events.ERROR, function (event, data) {
                    console.warn('HLS error:', data.type, data.details, data.fatal);
                    const details = data.details || 'hls';
                    const fatal = Boolean(data.fatal);

                    if (isSourceExpired(data)) {
                        refreshSourcesAndReload(details, expiredSourceId(data));
                        return;
                    }

                    if (data.type === Hls.ErrorTypes.NETWORK_ERROR) {
                        if (['manifestLoadError', 'levelLoadError'].includes(details) && !hlsUsingProxy) {
                            hlsUsingProxy = true;
                            hls.loadSource(proxyUrl);
                            return;
                        }

                        if (details === 'fragLoadError' && isSegmentTooLarge(data)) {
                            dropToPlayableLevel(details);
                            return;
                        }

                        if (! fatal && details === 'fragLoadError') {
                            retrySegment(details);
                            return;
                        }

                        if (fatal) {
                            switchToNextSource(details);
                        }
                        return;
                    }

                    if (data.type === Hls.ErrorTypes.MEDIA_ERROR) {
                        if (details === 'bufferFullError') {
                            if (fatal) {
                                dropToPlayableLevel(details);
                            }
                            return;
                        }

                        if (details === 'bufferStalledError') {
                            if (fatal) {
                                recoverMedia(details);
                            }
                            return;
                        }

                        if (['bufferSeekOverHole', 'bufferAppendError', 'fragParsingError'].includes(details)) {
                            if (fatal) {
                                recoverMedia(details);
                            }
                            return;
                        }
                    }

                    if (fatal) {
                        switchToNextSource(details);
                    }
                });
                return;
            }

            document.getElementById('quality-section')?.classList.add('hidden');

            player.src = src.url;
            player.load();
            rebuildTracks();
            player.onerror = function () {
                if (!mp4TriedProxy) {
                    mp4TriedProxy = true;
                    mp4UsingProxy = true;
                    player.src = proxyUrl;
                    player.load();
                    autoplay();
                    return;
                }

                switchToNextSource('mp4');
            };
            autoplay();
        }

        function setQuality(level) {
            if (!hls) return;
            hls.currentLevel = level;
            document.querySelectorAll('.quality-btn').forEach(function (btn) {
                btn.classList.remove('ring-2', 'ring-purple-500');
                if (parseInt(btn.dataset.level) === level) {
                    btn.classList.add('ring-2', 'ring-purple-500');
                }
            });
        }

        function buildQualitySelector() {
            var container = document.getElementById('quality-selector');
            var section = document.getElementById('quality-section');
            if (!container || !section || !hls) return;
            container.innerHTML = '<button onclick="setQuality(-1)" class="quality-btn px-3 py-1 bg-gray-200 dark:bg-gray-800 hover:bg-gray-300 dark:hover:bg-gray-700 rounded text-sm text-gray-700 dark:text-gray-300 ring-2 ring-purple-500" data-level="-1">Auto</button>';
            hls.levels.forEach(function (level, i) {
                var label = level.height ? level.height + 'p' : (level.name ? level.name : 'Quality ' + i);
                var btn = document.createElement('button');
                btn.className = 'quality-btn px-3 py-1 bg-gray-200 dark:bg-gray-800 hover:bg-gray-300 dark:hover:bg-gray-700 rounded text-sm text-gray-700 dark:text-gray-300';
                btn.dataset.level = i;
                btn.textContent = label;
                btn.onclick = function () { setQuality(i); };
                container.appendChild(btn);
            });
            section.classList.remove('hidden');
        }

        function changeSource(index) {
            if (! userPaused) {
                playOverlay.classList.add('hidden');
            }
            loadSource(index);
            renderSourceButtons();
        }

        // ─── Subtitle System ────────────────────────────────────────────────

        function getSubUrl(sub) {
            return sub.proxy_path || sub.file_path;
        }

        function defaultSubtitleLanguage() {
            var chosen = subtitles.find(function (s) { return s.is_default; });
            var english = subtitles.find(function (s) { return s.language === 'en'; });

            return chosen ? chosen.language : (english ? 'en' : (subtitles[0] ? subtitles[0].language : null));
        }

        function desiredSubtitleLanguage() {
            if (userSubChoice) {
                return activeSubLang;
            }

            return activeSubLang || defaultSubtitleLanguage();
        }

        function applySubtitleModes() {
            if (!player || !player.textTracks) return;
            var wanted = desiredSubtitleLanguage();
            for (var i = 0; i < player.textTracks.length; i++) {
                var track = player.textTracks[i];
                track.mode = (wanted && track.language === wanted) ? 'showing' : 'disabled';
            }
        }

        function rebuildTracks() {
            if (!player) return;
            var existingTracks = player.querySelectorAll('track');
            Array.prototype.forEach.call(existingTracks, function (t) { t.remove(); });

            subtitles.forEach(function (sub) {
                var track = document.createElement('track');
                track.kind = 'subtitles';
                track.srclang = sub.language;
                track.label = sub.label;

                if (sub.language === activeSubLang && subtitleOffset !== 0) {
                    var origUrl = getSubUrl(sub);
                    fetchAndAdjustVtt(origUrl, subtitleOffset, function (blobUrl) {
                        track.src = blobUrl;
                        track.addEventListener('load', applySubtitleModes);
                    });
                } else {
                    track.src = getSubUrl(sub);
                }

                track.default = !userSubChoice && sub.language === defaultSubtitleLanguage();
                player.appendChild(track);
            });

            applySubtitleModes();
        }

        function fetchAndAdjustVtt(url, offset, callback) {
            if (originalVttCache[url]) {
                callback(adjustVttBlob(originalVttCache[url], offset));
                return;
            }
            fetch(url).then(function (r) { return r.text(); }).then(function (vtt) {
                originalVttCache[url] = vtt;
                callback(adjustVttBlob(vtt, offset));
            }).catch(function () {
                callback(url);
            });
        }

        function adjustVttBlob(vtt, offset) {
            if (offset === 0) {
                var blob = new Blob([vtt], { type: 'text/vtt' });
                return URL.createObjectURL(blob);
            }
            var adjusted = vtt.replace(/(\d{2}):(\d{2}):(\d{2})\.(\d{3})/g, function (match, h, m, s, ms) {
                var totalMs = (parseInt(h) * 3600 + parseInt(m) * 60 + parseFloat(s)) * 1000 + parseInt(ms);
                totalMs += offset * 1000;
                if (totalMs < 0) totalMs = 0;
                var nh = String(Math.floor(totalMs / 3600000)).padStart(2, '0');
                var nm = String(Math.floor((totalMs % 3600000) / 60000)).padStart(2, '0');
                var ns = String(Math.floor((totalMs % 60000) / 1000)).padStart(2, '0');
                var nms = String(Math.floor(totalMs % 1000)).padStart(3, '0');
                return nh + ':' + nm + ':' + ns + '.' + nms;
            });
            var blob = new Blob([adjusted], { type: 'text/vtt' });
            return URL.createObjectURL(blob);
        }

        function selectSubtitle(lang) {
            if (!player) return;

            userSubChoice = true;
            activeSubLang = lang;

            document.querySelectorAll('.sub-btn').forEach(function (btn) {
                btn.classList.remove('active', 'ring-2', 'ring-purple-500');
                btn.style.boxShadow = 'none';
            });

            if (lang) {
                var activeBtn = document.querySelector('.sub-' + lang);
                if (activeBtn) {
                    activeBtn.classList.add('active', 'ring-2', 'ring-purple-500');
                    activeBtn.style.boxShadow = '0 0 0 2px rgb(168 85 247)';
                }
                showSubToast('Subtitles: ' + (LANG_LABELS[lang] || lang.toUpperCase()));
                applySubtitleModes();
            } else {
                var offBtn = document.querySelector('.sub-off');
                if (offBtn) {
                    offBtn.classList.add('active', 'ring-2', 'ring-purple-500');
                    offBtn.style.boxShadow = '0 0 0 2px rgb(168 85 247)';
                }
                showSubToast('Subtitles: Off');
                applySubtitleModes();
            }

            localStorage.setItem(STORAGE_KEY_SUB, lang || '');
        }

        function selectSubtitleByLang(lang) {
            selectSubtitle(lang);
        }

        function cycleSubtitle() {
            var langs = subtitles.map(function (s) { return s.language; });
            var idx = activeSubLang ? langs.indexOf(activeSubLang) : -1;
            if (idx < 0 || idx >= langs.length - 1) {
                selectSubtitle(null);
            } else {
                selectSubtitle(langs[idx + 1]);
            }
        }

        function adjustOffset(delta) {
            subtitleOffset += delta;
            if (Math.abs(subtitleOffset) < 0.1) subtitleOffset = 0;
            var hud = document.getElementById('subtitle-hud');
            if (hud) {
                var sign = subtitleOffset >= 0 ? '+' : '';
                hud.textContent = 'Sub ' + sign + subtitleOffset.toFixed(1) + 's';
                hud.classList.add('show');
                clearTimeout(hud._hideTimer);
                hud._hideTimer = setTimeout(function () { hud.classList.remove('show'); }, 2000);
            }
            rebuildTracks();
            if (activeSubLang) {
                selectSubtitle(activeSubLang);
            }
        }

        function showSubToast(msg) {
            var toast = document.getElementById('sub-toast');
            if (!toast) return;
            toast.textContent = msg;
            toast.classList.add('show');
            clearTimeout(toast._hideTimer);
            toast._hideTimer = setTimeout(function () { toast.classList.remove('show'); }, 2000);
        }

        function downloadSubtitle(lang) {
            var sub = subtitles.find(function (s) { return s.language === lang; });
            if (!sub) return;
            var url = getSubUrl(sub);
            fetch(url).then(function (r) { return r.blob(); }).then(function (blob) {
                var a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = 'subtitle_' + lang + '.vtt';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(a.href);
            }).catch(function () { });
        }

        // ─── Subtitle Settings ──────────────────────────────────────────────

        function toggleSubSettings() {
            var panel = document.getElementById('sub-settings-panel');
            if (panel) panel.classList.toggle('hidden');
        }

        function setSubSize(size) {
            if (!player) return;

            ['sm', 'md', 'lg'].forEach(function (s) {
                player.classList.remove('subtitle-' + s);
            });
            if (size !== 'md') player.classList.add('subtitle-' + size);
            document.querySelectorAll('.sub-size-btn').forEach(function (btn) {
                btn.classList.remove('ring-2', 'ring-purple-500');
                if (btn.dataset.size === size) btn.classList.add('ring-2', 'ring-purple-500');
            });
            localStorage.setItem(STORAGE_KEY_SIZE, size);
        }

        function setSubBg(bg) {
            if (!player) return;

            ['off', 'semi', 'solid'].forEach(function (b) {
                player.classList.remove('subtitle-bg-' + b);
            });
            if (bg !== 'semi') player.classList.add('subtitle-bg-' + bg);
            document.querySelectorAll('.sub-bg-btn').forEach(function (btn) {
                btn.classList.remove('ring-2', 'ring-purple-500');
                if (btn.dataset.bg === bg) btn.classList.add('ring-2', 'ring-purple-500');
            });
            localStorage.setItem(STORAGE_KEY_BG, bg);
        }

        function loadSubSettings() {
            var size = localStorage.getItem(STORAGE_KEY_SIZE) || 'md';
            var bg = localStorage.getItem(STORAGE_KEY_BG) || 'semi';
            setSubSize(size);
            setSubBg(bg);
        }

        function startDownload() {
            const button = document.getElementById('download-btn');
            const statusEl = document.getElementById('download-status');
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = csrfMeta ? csrfMeta.content : '';

            if (! isLoggedIn) {
                window.location.href = loginUrl;
                return;
            }

            const source = sources[currentSourceIndex];
            if (! source || ! source.id) {
                statusEl.textContent = 'No video source available';
                return;
            }

            const proceed = function (adToken) {
                button.disabled = true;
                statusEl.textContent = 'Preparing download...';

                fetch(downloadEndpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ source_id: source.id, ad_token: adToken || '' })
                })
                    .then(function (response) {
                        return response.json().then(function (data) {
                            return { ok: response.ok, data: data };
                        });
                    })
                    .then(function (result) {
                        if (! result.ok) {
                            throw new Error(result.data.error || 'Download failed');
                        }
                        const link = document.createElement('a');
                        link.href = result.data.url;
                        link.download = result.data.filename || 'episode.ts';
                        document.body.appendChild(link);
                        link.click();
                        link.remove();
                        statusEl.textContent = 'Download ready';
                    })
                    .catch(function (error) {
                        statusEl.textContent = error.message || 'Download failed';
                    })
                    .finally(function () {
                        button.disabled = false;
                    });
            };

            if (isPremium) {
                proceed('');
                return;
            }

            const showAd = window[monetagSdkFunction];
            if (typeof showAd !== 'function') {
                statusEl.textContent = 'The rewarded ad is still loading. Please try again.';
                return;
            }

            const ymid = 'download-' + source.id + '-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8);
            statusEl.textContent = 'Watch the rewarded ad to unlock this download...';

            Promise.resolve()
                .then(function () {
                    return showAd({ ymid: ymid });
                })
                .then(function (result) {
                    const event = result && result.event && typeof result.event === 'object'
                        ? result.event
                        : (result && typeof result === 'object' ? result : {});
                    return fetch(monetagRewardEndpoint, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ ymid: ymid, event: event })
                    });
                })
                .then(function (response) {
                    return response.json().then(function (data) {
                        return { ok: response.ok, data: data };
                    });
                })
                .then(function (result) {
                    if (! result.ok) {
                        throw new Error(result.data.error || 'Ad reward was not confirmed');
                    }
                    proceed(result.data.token);
                })
                .catch(function (error) {
                    statusEl.textContent = error && error.message ? error.message : 'Ad reward was not confirmed';
                });
        }

        // ─── Initialization ────────────────────────────────────────────────

        document.addEventListener('DOMContentLoaded', function () {
            var savedLang = localStorage.getItem(STORAGE_KEY_SUB);
            if (savedLang !== null) {
                userSubChoice = true;
                if (savedLang === '') {
                    activeSubLang = null;
                } else if (subtitles.some(function (s) { return s.language === savedLang; })) {
                    activeSubLang = savedLang;
                }
            } else {
                activeSubLang = defaultSubtitleLanguage();
            }
            loadSubSettings();
            renderSourceButtons();
            pollSources();
            if (sources.length > 0) loadSource(0);
            setTimeout(function () {
                if (activeSubLang) {
                    selectSubtitle(activeSubLang);
                } else if (userSubChoice && subtitles.length > 0) {
                    selectSubtitle(null);
                } else {
                    applySubtitleModes();
                }
            }, 1000);
        });

        // ─── Keyboard Shortcuts ────────────────────────────────────────────

        document.addEventListener('keydown', function (e) {
            if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
            if (embedPlayer && !embedPlayer.classList.contains('hidden')) return;

            switch (e.key) {
                case 's':
                case 'S':
                    e.preventDefault();
                    cycleSubtitle();
                    break;
                case '[':
                    e.preventDefault();
                    adjustOffset(-0.5);
                    break;
                case ']':
                    e.preventDefault();
                    adjustOffset(0.5);
                    break;
            }
        });

        // ─── Video Events ──────────────────────────────────────────────────

        if (player) {
            player.addEventListener('timeupdate', function () {
                if (Math.floor(player.currentTime) % 10 === 0) {
                    saveProgress(Math.floor(player.currentTime), Math.floor(player.duration));
                }
            });
            player.addEventListener('error', function () {
                console.warn('Video error:', player.error ? player.error.message : 'unknown', 'code:', player.error ? player.error.code : 'none');
            });
            player.addEventListener('loadedmetadata', function () {
                console.log('Video loaded, duration:', player.duration);
                if (activeSubLang) {
                    setTimeout(function () { selectSubtitle(activeSubLang); }, 500);
                } else {
                    setTimeout(applySubtitleModes, 500);
                }
            });
            player.textTracks.addEventListener('addtrack', applySubtitleModes);
        }

        function saveProgress(progress, duration) {
            fetch('<?php echo e(route("progress.save")); ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '<?php echo e(csrf_token()); ?>'
                },
                body: JSON.stringify({
                    episode_id: <?php echo e($episode->id); ?>,
                    progress: progress,
                    duration: duration
                })
            });
        }
    </script>
<?php $__env->stopPush(); ?>
<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\xampp\htdocs\AniMex\resources\views\anime\stream.blade.php ENDPATH**/ ?>