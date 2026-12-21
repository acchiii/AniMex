@extends('layouts.app')

@section('title', ($anime->title_english ?: $anime->title) . ' Episode ' . $episode->number . ' - AnimeHell')
@section('meta_description', 'Watch ' . ($anime->title_english ?: $anime->title) . ' episode ' . $episode->number . ' on AnimeHell.')
@section('og_type', 'video.episode')
@section('og_image', $anime->cover_image ? (str_starts_with($anime->cover_image, 'http') ? $anime->cover_image : asset('storage/' . $anime->cover_image)) : asset('og-image.svg'))

@section('content')
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        @if(session('warning'))
            <div class="mb-4 p-3 bg-yellow-900/50 border border-yellow-700 rounded-lg text-yellow-200 text-sm">
                {{ session('warning') }}
            </div>
        @endif
        <div class="aspect-video bg-black rounded-lg overflow-hidden mb-4 relative" id="player-container">
            @php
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
                $initialSource = $episode->sources->first();
            @endphp
            <video id="video-player" class="w-full h-full {{ $initialSource && $initialSource->type === 'embed' ? 'hidden' : '' }}"
                controls preload="metadata">
                @foreach($visibleSubtitles as $sub)
                    @php
                        $subParsed = parse_url($sub['file_path']);
                        $isExternal = $subParsed && isset($subParsed['host']) && $subParsed['host'] !== request()->getHost();
                        $subUrl = $isExternal
                            ? route('proxy.subtitle', array_filter([
                                'url' => $sub['file_path'],
                                'source' => $subtitleSourceId,
                            ]))
                            : $sub['file_path'];
                    @endphp
                    <track kind="subtitles" src="{{ $subUrl }}" srclang="{{ $sub['language'] }}" label="{{ $sub['label'] }}" @if($sub['language'] === $defaultSubtitleLanguage) default @endif>
                @endforeach
            </video>
            <iframe id="embed-player" class="w-full h-full {{ $initialSource && $initialSource->type === 'embed' ? '' : 'hidden' }}"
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
            <div class="absolute top-3 right-3 z-30 flex items-center gap-2">
                <button id="player-controls-toggle" type="button" onclick="togglePlayerPanel()"
                    class="px-2.5 py-1.5 rounded bg-black/65 text-white text-xs hover:bg-black/80 transition">
                    CC / Quality
                </button>
                <button id="player-fullscreen-btn" type="button" onclick="togglePlayerFullscreen()"
                    class="px-2.5 py-1.5 rounded bg-black/65 text-white text-xs hover:bg-black/80 transition" aria-label="Toggle fullscreen" title="Fullscreen">
                    <svg id="player-fullscreen-icon-enter" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 3H5a2 2 0 00-2 2v3m18 0V5a2 2 0 00-2-2h-3m0 18h3a2 2 0 002-2v-3M3 16v3a2 2 0 002 2h3"/></svg>
                    <svg id="player-fullscreen-icon-exit" class="w-4 h-4 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9V4m0 5H4m11 0h5m-5 0V4m0 11v5m0-5h5M9 15H4m5 0v5"/></svg>
                </button>
            </div>
            <div id="player-controls-panel" class="hidden absolute top-12 right-3 z-30 w-72 max-w-[calc(100%-1.5rem)] max-h-[calc(100%-4rem)] overflow-auto rounded-lg bg-black/80 text-white p-3 text-xs backdrop-blur">
                <div class="mb-3 hidden" id="quality-section" data-quality-section>
                    <div class="text-[11px] uppercase tracking-wide text-gray-300 mb-2">Quality</div>
                    <div id="quality-selector" data-quality-selector class="flex flex-wrap gap-1.5">
                        <button onclick="setQuality(-1, true)" class="quality-btn px-2 py-1 bg-white/10 hover:bg-white/20 rounded text-xs text-gray-100" data-level="-1">Auto</button>
                    </div>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <div class="text-[11px] uppercase tracking-wide text-gray-300">Subtitles</div>
                        <button id="sub-settings-btn" onclick="toggleSubSettings()" class="p-1 rounded hover:bg-white/10 text-gray-300" title="Subtitle settings">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        </button>
                    </div>
                    <div class="flex flex-wrap gap-1.5 items-center" id="subtitle-buttons" data-subtitle-buttons>
                        <button onclick="selectSubtitle(null)" class="sub-btn sub-off px-2 py-1 rounded text-xs transition bg-white/10" data-sub-lang="">Off</button>
                        @foreach($visibleSubtitles as $subtitle)
                            <button onclick="selectSubtitle('{{ $subtitle['language'] }}')" class="sub-btn sub-{{ $subtitle['language'] }} px-2 py-1 rounded text-xs transition bg-white/10" data-sub-lang="{{ $subtitle['language'] }}">
                                {{ $subtitle['label'] }}
                            </button>
                        @endforeach
                    </div>
                    <div id="sub-settings-panel" data-sub-settings-panel class="hidden mt-2 p-2 bg-white/10 rounded">
                        <div class="flex flex-wrap gap-3">
                            <div>
                                <label class="text-[11px] text-gray-300 block mb-1">Font Size</label>
                                <div class="flex gap-1">
                                    <button onclick="setSubSize('sm')" class="sub-size-btn px-2 py-1 text-xs rounded bg-white/10 hover:bg-white/20 text-gray-100" data-size="sm">A</button>
                                    <button onclick="setSubSize('md')" class="sub-size-btn px-2 py-1 text-sm rounded bg-white/10 ring-2 ring-purple-500 text-gray-100" data-size="md">A</button>
                                    <button onclick="setSubSize('lg')" class="sub-size-btn px-2 py-1 text-base rounded bg-white/10 hover:bg-white/20 text-gray-100" data-size="lg">A</button>
                                </div>
                            </div>
                            <div>
                                <label class="text-[11px] text-gray-300 block mb-1">Background</label>
                                <div class="flex gap-1">
                                    <button onclick="setSubBg('off')" class="sub-bg-btn px-2 py-1 text-xs rounded bg-white/10 hover:bg-white/20 text-gray-100" data-bg="off">Off</button>
                                    <button onclick="setSubBg('semi')" class="sub-bg-btn px-2 py-1 text-xs rounded bg-white/10 ring-2 ring-purple-500 text-gray-100" data-bg="semi">Semi</button>
                                    <button onclick="setSubBg('solid')" class="sub-bg-btn px-2 py-1 text-xs rounded bg-white/10 hover:bg-white/20 text-gray-100" data-bg="solid">Solid</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div id="sources-status" class="absolute inset-0 flex items-center justify-center text-gray-500 dark:text-gray-400 {{ $initialSource ? 'hidden' : '' }}">
                <div class="text-center px-4">
                    @if($sourcesPending)
                        <div id="sources-status-spinner" class="animate-spin rounded-full h-10 w-10 border-b-2 border-purple-500 mx-auto mb-3"></div>
                        <p id="sources-status-text">Finding video sources...</p>
                    @else
                        <svg id="sources-status-icon" class="w-16 h-16 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z">
                            </path></svg>
                        <p id="sources-status-text">No video sources available</p>
                    @endif
                </div>
            </div>

        </div>

        @if($bannerAd)
        <div class="mb-4">
            <a href="{{ $bannerAd->target_url }}" target="_blank" rel="sponsored noopener"
               class="group flex items-center gap-3 p-2.5 bg-gray-100 dark:bg-gray-800/80 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-800 transition-all border border-gray-200 dark:border-gray-700/50">
                <div class="flex-shrink-0 w-20 h-12 rounded overflow-hidden bg-gray-300 dark:bg-gray-700">
                    <img src="{{ $bannerAd->image_url }}" alt="{{ $bannerAd->title }}"
                         class="w-full h-full object-cover group-hover:scale-105 transition-transform" loading="lazy" decoding="async">
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-semibold text-gray-900 dark:text-white truncate">{{ $bannerAd->title }}</p>
                    <p class="text-[10px] text-gray-500 dark:text-gray-400 truncate">Sponsored</p>
                </div>
                <svg class="w-4 h-4 flex-shrink-0 text-gray-400 dark:text-gray-500 group-hover:text-gray-600 dark:group-hover:text-gray-300 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                </svg>
            </a>
        </div>
        @endif

        <div class="flex items-center justify-between mb-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $anime->title_english ?: $anime->title }}
                </h1>
                <p class="text-gray-600 dark:text-gray-400">{{ \App\Support\EpisodeTitle::label($episode->title, (int) $episode->number) }}</p>
            </div>

            {{-- Next and Prev --}}

            <div class="flex items-center gap-2">
                @if($prevEpisode)
                    <a href="{{ route('anime.stream', ['slug' => $anime->slug, 'episodeNumber' => $prevEpisode->number]) }}"
                        class="px-4 py-2 bg-gray-200 dark:bg-gray-800 hover:bg-gray-300 dark:hover:bg-gray-700 rounded-lg transition text-gray-900 dark:text-white">
                        {{-- Prev Episode --}}
                       <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Previous">
  <path d="M15 5l-7 7 7 7"/>
</svg>
                    </a>
                @endif
                @if($nextEpisode)
                    <a href="{{ route('anime.stream', ['slug' => $anime->slug, 'episodeNumber' => $nextEpisode->number]) }}"
                        class="px-4 py-2 bg-gray-200 dark:bg-gray-800 hover:bg-gray-300 dark:hover:bg-gray-700 rounded-lg transition text-gray-900 dark:text-white">
                         {{-- Next Episode --}}
                  <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Next">
  <path d="M9 5l7 7-7 7"/>
</svg>
                    </a>
                @endif
            </div>
        </div>

        <div id="source-selector-container" class="mb-4 {{ $episode->sources->count() > 1 ? '' : 'hidden' }}">
            <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Video Source</h3>
            <div id="source-buttons" class="flex flex-wrap gap-2"></div>
        </div>

        <div class="mb-4 hidden" data-quality-section>
            <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Quality</h3>
            <div data-quality-selector class="flex flex-wrap gap-2">
                <button onclick="setQuality(-1, true)" class="quality-btn px-3 py-1 bg-gray-200 dark:bg-gray-800 hover:bg-gray-300 dark:hover:bg-gray-700 rounded text-sm text-gray-700 dark:text-gray-300" data-level="-1">Auto</button>
            </div>
        </div>

        @if($visibleSubtitles->count() > 0)
            <div class="mb-4">
                <div class="flex items-center gap-2 mb-2">
                    <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300">Subtitles</h3>
                    <button onclick="toggleSubSettings()" class="p-1 rounded hover:bg-gray-200 dark:hover:bg-gray-700 text-gray-500 dark:text-gray-400" title="Subtitle settings">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    </button>
                </div>
                <div class="flex flex-wrap gap-2 items-center" data-subtitle-buttons>
                    <button onclick="selectSubtitle(null)" class="sub-btn sub-off px-3 py-1 rounded text-sm transition" data-sub-lang="">Off</button>
                    @foreach($visibleSubtitles as $subtitle)
                        <div class="flex items-center gap-1">
                            <button onclick="selectSubtitle('{{ $subtitle['language'] }}')" class="sub-btn sub-{{ $subtitle['language'] }} px-3 py-1 rounded text-sm transition" data-sub-lang="{{ $subtitle['language'] }}">
                                {{ $subtitle['label'] }}
                            </button>
                            <button onclick="downloadSubtitle('{{ $subtitle['language'] }}')" class="p-1 rounded hover:bg-gray-200 dark:hover:bg-gray-700 text-gray-500 dark:text-gray-400" title="Download {{ $subtitle['label'] }} subtitles">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </button>
                        </div>
                    @endforeach
                </div>
                <div data-sub-settings-panel class="hidden mt-2 p-3 bg-gray-100 dark:bg-gray-800 rounded-lg">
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
        @endif

        <div class="mb-4 flex flex-wrap items-center gap-3">
            <button id="download-btn" onclick="startDownload()"
                class="px-4 py-2 bg-purple-600 hover:bg-purple-700 disabled:opacity-60 disabled:cursor-not-allowed text-white rounded-lg transition text-sm font-medium">
                Download episode
            </button>
            <span id="download-status" class="text-sm text-gray-600 dark:text-gray-400"></span>
            <a id="download-ready-link" href="#" class="hidden text-sm font-medium text-green-700 dark:text-green-400 underline">
                Download MKV
            </a>
            <button id="download-continue-btn" onclick="return false"
                class="hidden px-3 py-2 bg-green-600 hover:bg-green-700 disabled:opacity-60 text-white rounded-lg transition text-sm font-medium">
                Continue download
            </button>
            <a id="download-ad-link" href="#" target="_blank" rel="sponsored noopener"
                class="hidden text-sm text-purple-600 dark:text-purple-400 underline hidden">Open ad manually</a>
        </div>

        @if($episodes->count() > 1)
            <div class="mt-8">
                <h2 class="text-xl font-bold text-gray-900 dark:text-white mb-4">Episodes</h2>
                <div class="max-h-[50vh] overflow-y-auto overscroll-contain p-2">
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-2">
                        @foreach($episodes as $ep)
                            <a href="{{ route('anime.stream', ['slug' => $anime->slug, 'episodeNumber' => $ep->number]) }}"
                                class="flex flex-col items-center gap-1 p-2 rounded-lg transition text-center
                                    @if($ep->id === $episode->id)
                                        bg-purple-600 text-white ring-2 ring-purple-400
                                    @else
                                        bg-white dark:bg-gray-900 hover:bg-gray-100 dark:hover:bg-gray-800
                                    @endif
                                    @if($ep->is_filler) ring-1 ring-yellow-600 @endif">
                                <span class="text-xs font-medium {{ $ep->id === $episode->id ? 'text-white' : 'text-gray-900 dark:text-white' }} leading-tight truncate w-full">{{ \App\Support\EpisodeTitle::title($ep->title, (int) $ep->number) }}</span>
                                <span class="text-[10px] {{ $ep->id === $episode->id ? 'text-purple-100' : 'text-gray-500 dark:text-gray-400' }}">EP {{ $ep->number }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        <div id="episode-after-list-slot" class="mt-3 min-h-[90px]" data-vignette-slot></div>

        {{-- Back btutton with title remove sa --}}
        {{-- <div class="mt-4">
            <a href="{{ route('anime.show', $anime->slug) }}"
                class="text-purple-600 dark:text-purple-500 hover:text-purple-700 dark:hover:text-purple-400">
                Back
            </a>
        </div> --}}
    </div>
<div id="sub-toast"></div>
@endsection

@push('styles')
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
    #player-controls-panel .sub-btn,
    #player-controls-panel .quality-btn,
    #player-controls-panel .sub-size-btn,
    #player-controls-panel .sub-bg-btn {
        background: rgba(255,255,255,0.1);
        color: rgb(243 244 246);
    }
    #player-controls-panel .sub-btn:hover,
    #player-controls-panel .quality-btn:hover,
    #player-controls-panel .sub-size-btn:hover,
    #player-controls-panel .sub-bg-btn:hover {
        background: rgba(255,255,255,0.2);
    }
    #player-container:fullscreen,
    #player-container:-webkit-full-screen {
        width: 100vw;
        height: 100vh;
        max-width: none;
        border-radius: 0;
        background: #000;
    }
    #player-container:fullscreen video,
    #player-container:fullscreen iframe,
    #player-container:-webkit-full-screen video,
    #player-container:-webkit-full-screen iframe {
        width: 100%;
        height: 100%;
    }
    #player-container:fullscreen #player-controls-toggle,
    #player-container:fullscreen #player-fullscreen-btn,
    #player-container:fullscreen #player-controls-panel,
    #player-container:-webkit-full-screen #player-controls-toggle,
    #player-container:-webkit-full-screen #player-fullscreen-btn,
    #player-container:-webkit-full-screen #player-controls-panel {
        z-index: 2147483647;
    }
</style>
@endpush

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/hls.js@1.5.20/dist/hls.min.js"></script>
    @php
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
    @endphp
    <script>
        const sources = @json($sourcesData);
        const subtitles = @json($subtitlesData);
        const sourcesPending = @json($sourcesPending);
        const sourcesEndpoint = @json(route('anime.sources', ['anime' => $anime->slug, 'episode' => $episode->id]));
        const nextEpisodeUrl = @json($nextEpisode ? route('anime.stream', ['slug' => $anime->slug, 'episodeNumber' => $nextEpisode->number]) : null);
        const nextSourcesEndpoint = @json($nextEpisode ? route('anime.sources', ['anime' => $anime->slug, 'episode' => $nextEpisode->id]) : null);
        const downloadEndpoint = @json(route('anime.download', ['anime' => $anime->slug, 'episode' => $episode->id]));
        const monetagRewardEndpoint = @json(route('ads.monetag.reward-token'));
        const monetagDirectLinkUrl = @json((string) config('ads.monetag.direct_link.url'));
        const monetagDirectLinkZoneId = @json((string) config('ads.monetag.direct_link.zone_id'));
        const vignetteZoneId = @json((string) config('ads.monetag.vignette.zone_id'));
        const vignetteScriptUrl = @json((string) config('ads.monetag.vignette.script_url'));
        const loginUrl = @json(route('login'));
        const isLoggedIn = @json(auth()->check());
        const isPremium = @json(auth()->check() && auth()->user()->isPremium());
        const sourceFailureEndpoint = @json(route('anime.source.failed', ['source' => 0]));
        const FULLSCREEN_RESUME_KEY = 'animex_resume_player_fullscreen';
        if (!window.__animexVignetteLoaded && vignetteZoneId && vignetteScriptUrl) {
            window.__animexVignetteLoaded = true;
            (function (s) {
                s.dataset.zone = vignetteZoneId;
                s.dataset.cfasync = 'false';
                s.async = true;
                s.src = vignetteScriptUrl;
            })([document.documentElement, document.body].filter(Boolean).pop().appendChild(document.createElement('script')));
        }
        let sourcePolls = 0;
        let switchingSource = false;
        let sourceRefreshing = false;
        let playPromise = null;
        let nextEpisodePrefetched = false;
        let nextEpisodePrefetchInFlight = false;
        let nextEpisodePrefetchAttempts = 0;
        let nextEpisodeNavigating = false;
        let userSelectedQuality = false;
        const blockedLevels = new Set();
        const blockedSources = new Set();

        function setSourcesStatus(message, state) {
            const statusEl = document.getElementById('sources-status');
            const textEl = document.getElementById('sources-status-text');
            const spinner = document.getElementById('sources-status-spinner');
            const icon = document.getElementById('sources-status-icon');
            if (!statusEl) return;
            statusEl.classList.remove('hidden');
            if (textEl) textEl.textContent = message;
            if (spinner) spinner.classList.toggle('hidden', state !== 'loading');
            if (icon) icon.classList.toggle('hidden', state === 'loading');
        }

        function showSourceLookupFailure(error) {
            if (error) console.log('Source lookup failed:', error);
            setSourcesStatus('This episode is not released yet!', 'error');
        }

        function hideSourcesStatus() {
            const statusEl = document.getElementById('sources-status');
            if (statusEl) statusEl.classList.add('hidden');
        }

        function pollSources() {
            if (sourcePolls >= 24) {
                if (sources.length === 0) {
                    setSourcesStatus('No video sources available. Please try again later.', 'error');
                }
                return;
            }
            sourcePolls++;
            const controller = new AbortController();
            const timeoutId = setTimeout(function () { controller.abort(); }, 45000);

            fetch(sourcesEndpoint, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal
            })
                .then(function (response) {
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    return response.json();
                })
                .then(function (data) {
                    if (data.status === 'ready') {
                        applySourcesPayload(data);
                        return;
                    }
                    if (data.status === 'error') {
                        showSourceLookupFailure(data.error || 'No video sources available');
                        return;
                    }
                    setTimeout(pollSources, 2500);
                })
                .catch(function () {
                    if (sourcePolls >= 24 && sources.length === 0) {
                        setSourcesStatus('Could not load video sources. Please try again later.', 'error');
                        return;
                    }
                    setTimeout(pollSources, 2500);
                })
                .finally(function () {
                    clearTimeout(timeoutId);
                });
        }

        function prefetchNextEpisode() {
            if (nextEpisodePrefetched || nextEpisodePrefetchInFlight || !nextSourcesEndpoint || nextEpisodePrefetchAttempts >= 24) return;
            nextEpisodePrefetchAttempts++;
            nextEpisodePrefetchInFlight = true;
            let retry = false;
            const controller = new AbortController();
            const timeoutId = setTimeout(function () { controller.abort(); }, 45000);

            fetch(nextSourcesEndpoint, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
                keepalive: true,
                signal: controller.signal
            })
                .then(function (response) {
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    return response.json();
                })
                .then(function (data) {
                    if (data.status === 'ready') {
                        nextEpisodePrefetched = true;
                    } else if (data.status === 'pending') {
                        retry = true;
                    }
                })
                .catch(function () { retry = true; })
                .finally(function () {
                    clearTimeout(timeoutId);
                    nextEpisodePrefetchInFlight = false;
                    if (retry && !nextEpisodePrefetched && nextEpisodePrefetchAttempts < 24) {
                        setTimeout(prefetchNextEpisode, 2500);
                    }
                });
        }

        function goToNextEpisode() {
            if (nextEpisodeNavigating || !nextEpisodeUrl) return;
            nextEpisodeNavigating = true;
            if (isPlayerFullscreen()) {
                const nextUrl = new URL(nextEpisodeUrl, window.location.origin);
                try {
                    sessionStorage.setItem(
                        FULLSCREEN_RESUME_KEY,
                        nextUrl.pathname + nextUrl.search
                    );
                } catch (error) {
                    console.warn('Could not preserve fullscreen for the next episode', error);
                }
            }
            window.location.href = nextEpisodeUrl;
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

        if (player) {
            player.addEventListener('play', function () {
                userPaused = false;
                suppressPauseEvent = false;
                if (playOverlay) playOverlay.classList.add('hidden');
            });
            player.addEventListener('playing', function () {
                userPaused = false;
                suppressPauseEvent = false;
                if (playOverlay) playOverlay.classList.add('hidden');
            });
            player.addEventListener('pause', function () {
                if (! suppressPauseEvent) {
                    userPaused = true;
                }
            });
        }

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
            if (!player) return;
            if (! player.paused) {
                suppressPauseEvent = true;
                player.pause();
            }
            userPaused = true;
            if (playOverlay) playOverlay.classList.remove('hidden');
        }

        function cancelPendingPlay() {
            if (!playPromise) return;
            playPromise.catch(function () {});
            playPromise = null;
        }

        function playPlayer() {
            if (!player) return Promise.resolve();
            if (playPromise) return playPromise;

            let pending;
            try {
                pending = player.play();
            } catch (e) {
                pending = Promise.reject(e);
            }

            if (!pending || typeof pending.then !== 'function') {
                return Promise.resolve();
            }

            playPromise = pending
                .catch(function (e) {
                    if (!e || e.name !== 'NotAllowedError') {
                        console.warn('playPlayer failed:', e);
                    }
                    showPlayOverlay();
                })
                .finally(function () {
                    playPromise = null;
                });

            return playPromise;
        }

        function safeStartLoad() {
            if (!hls || switchingSource) return;
            try {
                hls.startLoad();
            } catch (e) {
                console.warn('startLoad failed:', e);
            }
        }

        function autoplay() {
            if (userPaused) {
                showPlayOverlay();

                return;
            }

            playPlayer();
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
            blockedSources.clear();
            blockedLevels.clear();
            renderSourceButtons();

            if (sources.length === 0) {
                sourceRefreshing = false;
                showSourceLookupFailure((data && data.error) || 'No video sources available');
                return;
            }

            hideSourcesStatus();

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

        function dropToPlayableLevel(reason, blockCurrentLevel = false) {
            if (! hls || ! hls.levels || hls.levels.length < 2) {
                switchToNextSource(reason);
                return;
            }

            const currentIndex = hls.currentLevel >= 0 ? hls.currentLevel : hls.autoLevel;
            if (blockCurrentLevel && currentIndex >= 0) {
                blockedLevels.add(currentIndex);
            }

            const candidates = hls.levels
                .map(function (level, index) {
                    return {
                        index,
                        score: Number(level.height || 0) || Number(level.bitrate || 0) || index
                    };
                })
                .filter(function (candidate) { return ! blockedLevels.has(candidate.index); })
                .sort(function (a, b) { return a.score - b.score; });

            if (candidates.length === 0) {
                switchToNextSource(reason);
                return;
            }

            const lowestIndex = candidates[0].index;
            if (lowestIndex === currentIndex && hls.autoLevelEnabled === false) {
                switchToNextSource(reason);
                return;
            }

            console.warn('Dropping to lowest playable quality:', reason, lowestIndex);
            setQuality(lowestIndex);
            segmentRetryCount = 0;
            mediaRecoveryCount = 0;
            clearTimeout(recoveryTimer);
            recoveryTimer = null;

            if (! player.paused) {
                userPaused = false;
                playOverlay.classList.add('hidden');
                safeStartLoad();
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

        function retrySegment(reason, blockOnGiveUp = false) {
            segmentRetryCount++;
            if (segmentRetryCount > 3) {
                dropToPlayableLevel(reason, blockOnGiveUp);

                return;
            }

            clearTimeout(recoveryTimer);
            recoveryTimer = setTimeout(function () {
                if (hls && ! userPaused) {
                    safeStartLoad();
                }
            }, 300 * segmentRetryCount);
        }

        function switchToNextSource(reason) {
            if (switchingSource) return;
            switchingSource = true;

            const failedSource = sources[currentSourceIndex];
            if (failedSource) {
                blockedSources.add(failedSource.id);
            }
            if (reason !== 'segment-too-large') {
                reportSourceFailure();
            }
            console.warn('Source failed, switching:', reason);

            let nextIndex = currentSourceIndex + 1;
            while (nextIndex < sources.length && blockedSources.has(sources[nextIndex].id)) {
                nextIndex++;
            }

            if (nextIndex >= sources.length) {
                switchingSource = false;
                showPlayOverlay();
                if (reason === 'segment-too-large') {
                    setSourcesStatus('This video segment is too large to play. Try another source or quality.', 'error');

                    return;
                }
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
            if (playOverlay) playOverlay.classList.add('hidden');
            if (hls) { safeStartLoad(); }
            playPlayer();
        }

        function togglePlayerPanel() {
            var panel = document.getElementById('player-controls-panel');
            if (panel) panel.classList.toggle('hidden');
        }

        function getFullscreenElement() {
            return document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement || null;
        }

        function isPlayerFullscreen() {
            const container = document.getElementById('player-container');
            return !!container && getFullscreenElement() === container;
        }

        function syncFullscreenUi() {
            const active = isPlayerFullscreen();
            const enterIcon = document.getElementById('player-fullscreen-icon-enter');
            const exitIcon = document.getElementById('player-fullscreen-icon-exit');
            const btn = document.getElementById('player-fullscreen-btn');
            if (enterIcon) enterIcon.classList.toggle('hidden', active);
            if (exitIcon) exitIcon.classList.toggle('hidden', !active);
            if (btn) {
                btn.title = active ? 'Exit fullscreen' : 'Fullscreen';
                btn.setAttribute('aria-label', active ? 'Exit fullscreen' : 'Fullscreen');
            }
        }

        function resumePlayerFullscreen() {
            let targetUrl;
            try {
                targetUrl = sessionStorage.getItem(FULLSCREEN_RESUME_KEY);
            } catch (error) {
                console.warn('Could not restore fullscreen for the next episode', error);
                return;
            }

            if (!targetUrl) return;

            const currentUrl = window.location.pathname + window.location.search;
            if (targetUrl !== currentUrl) {
                sessionStorage.removeItem(FULLSCREEN_RESUME_KEY);
                return;
            }

            const container = document.getElementById('player-container');
            const request = container
                && (container.requestFullscreen || container.webkitRequestFullscreen || container.msRequestFullscreen);
            if (!request) {
                sessionStorage.removeItem(FULLSCREEN_RESUME_KEY);
                return;
            }

            let waitingForFullscreen = true;
            const cleanup = function () {
                container.removeEventListener('click', retryFullscreen);
                container.removeEventListener('keydown', retryFullscreen);
                ['fullscreenchange', 'webkitfullscreenchange', 'msfullscreenchange'].forEach(function (eventName) {
                    document.removeEventListener(eventName, onFullscreenChange);
                });
            };
            const onFullscreenChange = function () {
                if (!isPlayerFullscreen()) return;
                waitingForFullscreen = false;
                sessionStorage.removeItem(FULLSCREEN_RESUME_KEY);
                cleanup();
            };
            const retryFullscreen = function (event) {
                if (!waitingForFullscreen) return;
                if (event && event.target && event.target.closest
                    && event.target.closest('#player-fullscreen-btn')) return;
                if (isPlayerFullscreen()) {
                    waitingForFullscreen = false;
                    sessionStorage.removeItem(FULLSCREEN_RESUME_KEY);
                    cleanup();
                    return;
                }

                try {
                    Promise.resolve(request.call(container))
                        .then(function () {
                            waitingForFullscreen = false;
                            sessionStorage.removeItem(FULLSCREEN_RESUME_KEY);
                            cleanup();
                        })
                        .catch(function (error) {
                            if (error && error.name !== 'NotAllowedError') {
                                console.warn('Could not restore fullscreen for the next episode', error);
                            }
                        });
                } catch (error) {
                    if (error && error.name !== 'NotAllowedError') {
                        console.warn('Could not restore fullscreen for the next episode', error);
                    }
                }
            };

            container.addEventListener('click', retryFullscreen);
            container.addEventListener('keydown', retryFullscreen);
            ['fullscreenchange', 'webkitfullscreenchange', 'msfullscreenchange'].forEach(function (eventName) {
                document.addEventListener(eventName, onFullscreenChange);
            });
            retryFullscreen();
        }

        function togglePlayerFullscreen() {
            const container = document.getElementById('player-container');
            if (!container) return;
            if (isPlayerFullscreen()) {
                const exit = document.exitFullscreen || document.webkitExitFullscreen || document.msExitFullscreen;
                if (exit) Promise.resolve(exit.call(document)).catch(function () {});
                return;
            }
            const request = container.requestFullscreen || container.webkitRequestFullscreen || container.msRequestFullscreen;
            if (request) Promise.resolve(request.call(container)).catch(function () {});
        }

        function loadSource(index) {
            const src = sources[index];
            if (!src || !player) return;

            hideSourcesStatus();
            currentSourceIndex = index;
            suppressPauseEvent = true;
            setTimeout(function () { suppressPauseEvent = false; }, 150);
            clearTimeout(recoveryTimer);
            recoveryTimer = null;
            segmentRetryCount = 0;
            mediaRecoveryCount = 0;
            blockedLevels.clear();
            cancelPendingPlay();
            if (hls) { hls.destroy(); hls = null; }
            hlsUsingProxy = false;
            mp4UsingProxy = false;
            mp4TriedProxy = false;
            userSelectedQuality = false;
            player.onerror = null;

            player.classList.add('hidden');
            if (embedPlayer) embedPlayer.classList.add('hidden');
            player.removeAttribute('src');
            if (embedPlayer) embedPlayer.src = '';

            if (src.type === 'embed') {
                if (embedPlayer) {
                    embedPlayer.src = src.url;
                    embedPlayer.classList.remove('hidden');
                }
                if (embedOpenLink) {
                    embedOpenLink.href = src.url;
                    embedOpenLink.classList.remove('hidden');
                }
                document.querySelectorAll('[data-quality-section]').forEach(function (el) { el.classList.add('hidden'); });
                document.getElementById('player-controls-toggle')?.classList.add('hidden');
                document.getElementById('player-controls-panel')?.classList.add('hidden');
                document.getElementById('player-fullscreen-btn')?.classList.add('hidden');
                return;
            }

            if (embedOpenLink) embedOpenLink.classList.add('hidden');
            document.getElementById('player-controls-toggle')?.classList.remove('hidden');
            document.getElementById('player-fullscreen-btn')?.classList.remove('hidden');
            player.classList.remove('hidden');

            const proxyUrl = @json(route('proxy.source', ['source' => 0])).replace('/0', '/' + src.id);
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
                    applyDefaultQuality();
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
                            dropToPlayableLevel('segment-too-large', true);
                            return;
                        }

                        if (! fatal && details === 'fragLoadError') {
                            retrySegment(details, true);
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

            document.querySelectorAll('[data-quality-section]').forEach(function (el) { el.classList.add('hidden'); });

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

        function setQuality(level, userInitiated) {
            if (!hls) return;
            if (userInitiated) userSelectedQuality = true;
            hls.currentLevel = level;
            document.querySelectorAll('.quality-btn').forEach(function (btn) {
                const active = parseInt(btn.dataset.level, 10) === level;
                btn.classList.toggle('ring-2', active);
                btn.classList.toggle('ring-purple-500', active);
            });
        }

        function pickDefaultQualityLevel() {
            if (!hls || !Array.isArray(hls.levels) || hls.levels.length === 0) return -1;
            let exact720 = -1;
            let nearestBelow = -1;
            let nearestBelowHeight = -1;
            let nearestAbove = -1;
            let nearestAboveHeight = Infinity;
            hls.levels.forEach(function (level, index) {
                const h = Number(level.height || 0);
                if (h === 720 && exact720 === -1) exact720 = index;
                if (h > 0 && h <= 720 && h > nearestBelowHeight) {
                    nearestBelowHeight = h;
                    nearestBelow = index;
                }
                if (h > 720 && h < nearestAboveHeight) {
                    nearestAboveHeight = h;
                    nearestAbove = index;
                }
            });
            if (exact720 !== -1) return exact720;
            if (nearestBelow !== -1) return nearestBelow;
            if (nearestAbove !== -1) return nearestAbove;
            return 0;
        }

        function applyDefaultQuality() {
            if (!hls || userSelectedQuality) return;
            const level = pickDefaultQualityLevel();
            if (level < 0) return;
            hls.currentLevel = level;
            document.querySelectorAll('.quality-btn').forEach(function (btn) {
                const active = parseInt(btn.dataset.level, 10) === level;
                btn.classList.toggle('ring-2', active);
                btn.classList.toggle('ring-purple-500', active);
            });
        }

        function buildQualitySelector() {
            var containers = document.querySelectorAll('[data-quality-selector]');
            var sections = document.querySelectorAll('[data-quality-section]');
            if (!containers.length || !hls) return;
            containers.forEach(function (container) {
                var inOverlay = !!container.closest('#player-controls-panel');
                container.innerHTML = '';
                var autoBtn = document.createElement('button');
                autoBtn.className = inOverlay
                    ? 'quality-btn px-2 py-1 bg-white/10 hover:bg-white/20 rounded text-xs text-gray-100'
                    : 'quality-btn px-3 py-1 bg-gray-200 dark:bg-gray-800 hover:bg-gray-300 dark:hover:bg-gray-700 rounded text-sm text-gray-700 dark:text-gray-300';
                autoBtn.dataset.level = '-1';
                autoBtn.textContent = 'Auto';
                autoBtn.onclick = function () { setQuality(-1, true); };
                container.appendChild(autoBtn);

                hls.levels.forEach(function (level, i) {
                    var label = level.height ? level.height + 'p' : (level.name ? level.name : 'Quality ' + i);
                    var btn = document.createElement('button');
                    btn.className = inOverlay
                        ? 'quality-btn px-2 py-1 bg-white/10 hover:bg-white/20 rounded text-xs text-gray-100'
                        : 'quality-btn px-3 py-1 bg-gray-200 dark:bg-gray-800 hover:bg-gray-300 dark:hover:bg-gray-700 rounded text-sm text-gray-700 dark:text-gray-300';
                    btn.dataset.level = String(i);
                    btn.textContent = label;
                    btn.onclick = function () { setQuality(i, true); };
                    container.appendChild(btn);
                });
            });
            sections.forEach(function (section) { section.classList.toggle('hidden', !hls || !hls.levels || hls.levels.length === 0); });
        }

        function changeSource(index) {
            if (sources[index]) {
                blockedSources.delete(sources[index].id);
            }
            if (! userPaused && playOverlay) {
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

        function limitVttCueLines(vttText, maxLines) {
            maxLines = maxLines || 3;
            if (maxLines < 1) return vttText;
            var blocks = vttText.replace(/\r\n?/g, '\n').split(/\n\n+/);
            var output = [];

            blocks.forEach(function (block, index) {
                var trimmed = block.replace(/^\n+|\n+$/g, '');
                if (!trimmed) return;
                if (index === 0 && /^WEBVTT(\s|$)/.test(trimmed)) { output.push(trimmed); return; }
                if (/^(NOTE|STYLE|REGION)(\s|$)/.test(trimmed)) { output.push(trimmed); return; }

                var lines = trimmed.split('\n');
                var timingIndex = -1;
                for (var i = 0; i < lines.length; i++) {
                    if (lines[i].indexOf('-->') !== -1) { timingIndex = i; break; }
                }
                if (timingIndex === -1) { output.push(trimmed); return; }

                var prefix = lines.slice(0, timingIndex + 1);
                var cueLines = lines.slice(timingIndex + 1).filter(function (line) { return line.trim() !== ''; });
                if (cueLines.length > maxLines) {
                    var lastTwo = cueLines.slice(-2);
                    var firstMerged = cueLines.slice(0, -2).join(' ').replace(/\s+/g, ' ').trim();
                    cueLines = [firstMerged].concat(lastTwo).filter(function (line) { return line.trim() !== ''; });
                }
                output.push(prefix.concat(cueLines).join('\n'));
            });

            return output.join('\n\n') + '\n';
        }

        function adjustVttBlob(vtt, offset) {
            var adjusted = vtt;
            if (offset !== 0) {
                adjusted = adjusted.replace(/(\d{2}):(\d{2}):(\d{2})\.(\d{3})/g, function (match, h, m, s, ms) {
                    var totalMs = (parseInt(h) * 3600 + parseInt(m) * 60 + parseFloat(s)) * 1000 + parseInt(ms);
                    totalMs += offset * 1000;
                    if (totalMs < 0) totalMs = 0;
                    var nh = String(Math.floor(totalMs / 3600000)).padStart(2, '0');
                    var nm = String(Math.floor((totalMs % 3600000) / 60000)).padStart(2, '0');
                    var ns = String(Math.floor((totalMs % 60000) / 1000)).padStart(2, '0');
                    var nms = String(Math.floor(totalMs % 1000)).padStart(3, '0');
                    return nh + ':' + nm + ':' + ns + '.' + nms;
                });
            }
            adjusted = limitVttCueLines(adjusted, 3);
            var blob = new Blob([adjusted], { type: 'text/vtt' });
            return URL.createObjectURL(blob);
        }

        function selectSubtitle(lang) {
            if (!player) return;

            userSubChoice = true;
            activeSubLang = lang;

            document.querySelectorAll('.sub-btn').forEach(function (btn) {
                const match = (btn.dataset.subLang || '') === (lang || '');
                btn.classList.toggle('active', match);
                btn.classList.toggle('ring-2', match);
                btn.classList.toggle('ring-purple-500', match);
                btn.style.boxShadow = match ? '0 0 0 2px rgb(168 85 247)' : 'none';
            });

            if (lang) {
                showSubToast('Subtitles: ' + (LANG_LABELS[lang] || lang.toUpperCase()));
            } else {
                showSubToast('Subtitles: Off');
            }
            applySubtitleModes();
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
            document.querySelectorAll('[data-sub-settings-panel]').forEach(function (panel) {
                panel.classList.toggle('hidden');
            });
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
            const readyLink = document.getElementById('download-ready-link');
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = csrfMeta ? csrfMeta.content : '';
            readyLink.classList.add('hidden');

            if (! isLoggedIn) {
                const login = new URL(loginUrl, window.location.origin);
                login.searchParams.set(
                    'redirect',
                    window.location.pathname + window.location.search + window.location.hash
                );
                window.location.href = login.toString();
                return;
            }

            const source = sources[currentSourceIndex];
            if (! source || ! source.id) {
                statusEl.textContent = 'No video source available';
                return;
            }

            const proceed = function (adToken) {
                button.disabled = true;
                statusEl.textContent = 'Starting MKV download...';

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
                    .then(async function (response) {
                        if (!response.ok) {
                            const data = await response.json().catch(() => ({}));
                            throw new Error(data.error || 'Download failed');
                        }
                        const data = await response.json();
                        const showReadyLink = function (download) {
                            readyLink.href = download.url;
                            readyLink.download = download.filename || 'episode.mkv';
                            readyLink.classList.remove('hidden');
                            statusEl.textContent = 'Your MKV is ready.';
                            button.disabled = false;
                        };

                        if (data.status === 'ready' && data.url) {
                            showReadyLink(data);
                            return;
                        }
                        if (!data.status_url) {
                            throw new Error(data.error || 'Could not start the download');
                        }

                        statusEl.textContent = data.status === 'processing'
                            ? 'Preparing your MKV...'
                            : 'Download queued...';

                        const pollStatus = function () {
                            fetch(data.status_url, {
                                headers: { 'Accept': 'application/json' },
                                credentials: 'same-origin'
                            })
                                .then(async function (response) {
                                    const result = await response.json();
                                    if (!response.ok) {
                                        throw new Error(result.error || 'Could not check download status');
                                    }
                                    if (result.status === 'ready' && result.url) {
                                        showReadyLink(result);
                                        return;
                                    }
                                    if (result.status === 'failed') {
                                        throw new Error(result.error || 'Download failed');
                                    }
                                    statusEl.textContent = result.status === 'processing'
                                        ? 'Preparing your MKV...'
                                        : 'Download queued...';
                                    window.setTimeout(pollStatus, 5000);
                                })
                                .catch(function (error) {
                                    statusEl.textContent = error.message || 'Could not check download status';
                                    button.disabled = false;
                                });
                        };
                        window.setTimeout(pollStatus, 3000);
                    })
                    .catch(function (error) {
                        statusEl.textContent = error.message || 'Download failed';
                        button.disabled = false;
                    });
            };

            const requestRewardToken = function (ymid, event) {
                return fetch(monetagRewardEndpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ ymid: ymid, event: event })
                }).then(function (response) {
                    return response.json().then(function (data) {
                        return { ok: response.ok, data: data };
                    });
                });
            };

            const continueBtn = document.getElementById('download-continue-btn');
            const adLink = document.getElementById('download-ad-link');
            continueBtn.classList.add('hidden');
            adLink.classList.add('hidden');
            continueBtn.onclick = null;

            if (isPremium) {
                proceed('');
                return;
            }

            const ymid = 'download-' + source.id + '-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8);
            statusEl.textContent = 'Open the ad, then click Continue download.';
            adLink.href = monetagDirectLinkUrl;
            adLink.classList.remove('hidden');
            continueBtn.classList.remove('hidden');

            const opened = window.open(monetagDirectLinkUrl, '_blank', 'noopener,noreferrer');
            if (! opened) {
                statusEl.textContent = 'Pop-up was blocked. Open the ad manually, then click Continue download.';
            }

            continueBtn.onclick = function () {
                continueBtn.disabled = true;
                statusEl.textContent = 'Confirming ad...';

                requestRewardToken(ymid, {
                    completed: true,
                    source: 'direct_link',
                    zone_id: monetagDirectLinkZoneId,
                    url: monetagDirectLinkUrl
                })
                    .then(function (result) {
                        if (! result.ok) {
                            throw new Error(result.data.error || 'Ad reward was not confirmed');
                        }
                        continueBtn.classList.add('hidden');
                        adLink.classList.add('hidden');
                        proceed(result.data.token);
                    })
                    .catch(function (error) {
                        statusEl.textContent = error && error.message ? error.message : 'Ad reward was not confirmed';
                    })
                    .finally(function () {
                        continueBtn.disabled = false;
                    });
            };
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
            syncFullscreenUi();
            resumePlayerFullscreen();
            ['fullscreenchange', 'webkitfullscreenchange', 'msfullscreenchange'].forEach(function (evt) {
                document.addEventListener(evt, syncFullscreenUi);
            });
            if (sources.length === 0) {
                pollSources();
            } else {
                loadSource(0);
            }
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
            player.addEventListener('playing', function () { prefetchNextEpisode(); }, { once: true });
            player.addEventListener('ended', function () {
                const duration = Math.floor(player.duration || 0);
                if (duration > 0) saveProgress(duration, duration);
                goToNextEpisode();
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
            fetch('{{ route("progress.save") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                keepalive: true,
                body: JSON.stringify({
                    episode_id: {{ $episode->id }},
                    progress: progress,
                    duration: duration
                })
            }).catch(function () {});
        }
    </script>
@endpush