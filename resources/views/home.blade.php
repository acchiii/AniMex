@extends('layouts.app')

@section('title', 'AnimeHell - Watch Anime Online')
@section('meta_description', 'Discover and watch anime on AnimeHell. Browse trending, popular, and newly updated series.')

@section('content')

@if(! empty($homeErrors))
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
    <div class="rounded-lg border border-red-200 bg-red-50 dark:border-red-900/50 dark:bg-red-950/40 p-4 text-sm text-red-800 dark:text-red-200">
        <p class="font-semibold">Homepage data could not be loaded from Neon.</p>
        @foreach($homeErrors as $context => $message)
            <p class="mt-1 break-words"><span class="font-mono">{{ $context }}</span>: {{ $message }}</p>
        @endforeach
        <p class="mt-2"><a href="{{ route('health.db') }}" class="underline">Open full diagnostics</a></p>
    </div>
</div>
@endif

@push('styles')
<style>
  :root { --h-start: #f9fafb; --h-mid: rgba(249,250,251,0.7); --h-top: rgba(249,250,251,0.25); }
  .dark { --h-start: #0a0a0f; --h-mid: rgba(10,10,15,0.7); --h-top: rgba(10,10,15,0.25); }
  .hero-overlay { background: linear-gradient(to top, var(--h-start) 0%, var(--h-mid) 40%, var(--h-top) 70%, transparent 100%); }
  .line-clamp-3 { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
</style>
@endpush

{{-- Hero Section --}}
<div class="relative h-[70vh] overflow-hidden">
    @if($heroAnime->isNotEmpty())
        <img id="hero-bg" src="{{ $heroAnime->first()->cover_url }}" alt="" aria-hidden="true" loading="eager" fetchpriority="high" decoding="async" class="absolute inset-0 w-full h-full object-cover transition-opacity duration-500">
    @endif
    <div class="absolute inset-0 hero-overlay"></div>
    <div class="relative h-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-end pb-20">
        <div class="max-w-2xl" id="hero-content">
            @if($heroAnime->isNotEmpty())
                <h1 class="text-4xl md:text-5xl font-bold mb-4 text-gray-900 dark:text-white leading-tight">{{ $heroAnime->first()->title_english ?? $heroAnime->first()->title }}</h1>
                <p class="text-gray-600 dark:text-gray-400 mb-6 line-clamp-3 text-sm leading-relaxed">{{ $heroAnime->first()->synopsis }}</p>
                <div class="flex items-center gap-3">
                    <a href="{{ url('/anime/' . $heroAnime->first()->slug) }}" class="hero-watch bg-purple-600 hover:bg-purple-700 px-5 py-2.5 rounded-lg text-sm font-medium text-white transition flex items-center gap-2 shadow-sm shadow-purple-600/25">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM9.555 7.168A1 1 0 008 8v4a1 1 0 001.555.832l3-2a1 1 0 000-1.664l-3-2z" clip-rule="evenodd"/></svg>
                        Watch Now
                    </a>
                    <a href="{{ url('/anime/' . $heroAnime->first()->slug) }}" class="hero-details bg-gray-200/80 dark:bg-white/10 hover:bg-gray-300/80 dark:hover:bg-white/15 text-gray-900 dark:text-white px-5 py-2.5 rounded-lg text-sm font-medium transition">Details</a>
                </div>
            @endif
        </div>
    </div>
    @if($heroAnime->count() > 1)
    <div class="absolute bottom-6 left-1/2 -translate-x-1/2 flex items-center gap-1.5" id="hero-dots">
        @foreach($heroAnime as $i => $a)
            <button type="button" aria-label="Show slide {{ $i + 1 }}" aria-pressed="{{ $i === 0 ? 'true' : 'false' }}" onclick="setHeroSlide({{ $i }})" class="hero-dot flex h-11 w-11 items-center justify-center">
                <span class="hero-dot-indicator h-1.5 rounded-full transition-all {{ $i === 0 ? 'bg-purple-500 w-5' : 'bg-gray-400/60 dark:bg-white/30 hover:bg-gray-400 dark:hover:bg-white/50 w-1.5' }}"></span>
            </button>
        @endforeach
    </div>
    @endif
</div>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-12">

    @if($trending->isNotEmpty())
    <section>
        <div class="flex items-center justify-between mb-5">
            <h2 class="text-xl font-semibold text-gray-900 dark:text-white">Trending</h2>
            <a href="{{ route('anime.popular') }}" class="text-sm font-medium text-purple-600 dark:text-purple-400 hover:text-purple-700 dark:hover:text-purple-300 transition">
                {{-- View All --}}
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Next">
  <path d="M9 5l7 7-7 7"/>
</svg>

</a>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4">
            @foreach($trending->take(10) as $anime)
                <a href="{{ url('/anime/' . $anime->slug) }}" class="group">
                    <div class="relative aspect-[3/4] rounded-xl overflow-hidden bg-gray-200 dark:bg-gray-800 shadow-sm dark:shadow-none ring-1 ring-gray-200/60 dark:ring-gray-700/40 group-hover:ring-purple-400/50 dark:group-hover:ring-purple-500/50 transition {{ $anime->cover_image ? 'skeleton-shimmer' : '' }}">
                        @if($anime->cover_image)
                            <img src="{{ $anime->cover_thumbnail_url }}" srcset="{{ $anime->cover_thumbnail_url }} 1x, {{ $anime->cover_url }} 2x" alt="{{ $anime->title }}" class="w-full h-full object-cover opacity-0 group-hover:scale-[1.03] transition duration-300" loading="lazy" fetchpriority="low" decoding="async" onload="this.classList.remove('opacity-0'); this.parentElement.classList.remove('skeleton-shimmer')" onerror="this.style.display='none'; this.parentElement.classList.remove('skeleton-shimmer')">
                        @else
                            <div class="w-full h-full flex items-center justify-center text-gray-400 dark:text-gray-600 text-4xl font-bold">{{ substr($anime->title, 0, 1) }}</div>
                        @endif
                        @if($anime->is_trending)
                            <span class="absolute top-2 left-2 bg-purple-600/90 backdrop-blur-sm text-white text-[11px] px-2 py-0.5 rounded-md font-semibold">#{{ $loop->iteration }}</span>
                        @endif
                        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black via-black/70 to-transparent p-3 pt-12">
                            <h3 class="text-sm font-medium text-white truncate">{{ $anime->title_english ?? $anime->title }}</h3>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>
    </section>
    @endif

    @if($topRated->isNotEmpty())
    <section>
        <div class="flex items-center justify-between mb-5">
            <h2 class="text-xl font-semibold text-gray-900 dark:text-white">Top Rated</h2>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4">
            @foreach($topRated->take(10) as $anime)
                <a href="{{ url('/anime/' . $anime->slug) }}" class="group">
                    <div class="relative aspect-[3/4] rounded-xl overflow-hidden bg-gray-200 dark:bg-gray-800 shadow-sm dark:shadow-none ring-1 ring-gray-200/60 dark:ring-gray-700/40 group-hover:ring-purple-400/50 dark:group-hover:ring-purple-500/50 transition {{ $anime->cover_image ? 'skeleton-shimmer' : '' }}">
                        @if($anime->cover_image)
                            <img src="{{ $anime->cover_thumbnail_url }}" srcset="{{ $anime->cover_thumbnail_url }} 1x, {{ $anime->cover_url }} 2x" alt="{{ $anime->title }}" class="w-full h-full object-cover opacity-0 group-hover:scale-[1.03] transition duration-300" loading="lazy" fetchpriority="low" decoding="async" onload="this.classList.remove('opacity-0'); this.parentElement.classList.remove('skeleton-shimmer')" onerror="this.style.display='none'; this.parentElement.classList.remove('skeleton-shimmer')">
                        @else
                            <div class="w-full h-full flex items-center justify-center text-gray-400 dark:text-gray-600 text-4xl font-bold">{{ substr($anime->title, 0, 1) }}</div>
                        @endif
                        <span class="absolute top-2 right-2 bg-amber-400/90 backdrop-blur-sm text-amber-900 text-[11px] px-1.5 py-0.5 rounded-md font-semibold">{{ number_format($anime->score, 1) }}</span>
                        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black via-black/70 to-transparent p-3 pt-12">
                            <h3 class="text-sm font-medium text-white truncate">{{ $anime->title_english ?? $anime->title }}</h3>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>
    </section>
    @endif

    @if($ongoing->isNotEmpty())
    <section>
        <div class="flex items-center justify-between mb-5">
            <h2 class="text-xl font-semibold text-gray-900 dark:text-white">Ongoing</h2>
            <a href="{{ route('anime.index', ['status' => 'ongoing']) }}" class="text-sm font-medium text-purple-600 dark:text-purple-400 hover:text-purple-700 dark:hover:text-purple-300 transition">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Next">
                    <path d="M9 5l7 7-7 7"/>
                </svg>
            </a>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4">
            @foreach($ongoing as $anime)
                <a href="{{ url('/anime/' . $anime->slug) }}" class="group">
                    <div class="relative aspect-[3/4] rounded-xl overflow-hidden bg-gray-200 dark:bg-gray-800 shadow-sm dark:shadow-none ring-1 ring-gray-200/60 dark:ring-gray-700/40 group-hover:ring-purple-400/50 dark:group-hover:ring-purple-500/50 transition {{ $anime->cover_image ? 'skeleton-shimmer' : '' }}">
                        @if($anime->cover_image)
                            <img src="{{ $anime->cover_thumbnail_url }}" srcset="{{ $anime->cover_thumbnail_url }} 1x, {{ $anime->cover_url }} 2x" alt="{{ $anime->title }}" class="w-full h-full object-cover opacity-0 group-hover:scale-[1.03] transition duration-300" loading="lazy" fetchpriority="low" decoding="async" onload="this.classList.remove('opacity-0'); this.parentElement.classList.remove('skeleton-shimmer')" onerror="this.style.display='none'; this.parentElement.classList.remove('skeleton-shimmer')">
                        @else
                            <div class="w-full h-full flex items-center justify-center text-gray-400 dark:text-gray-600 text-4xl font-bold">{{ substr($anime->title, 0, 1) }}</div>
                        @endif
                        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black via-black/70 to-transparent p-3 pt-12">
                            <h3 class="text-sm font-medium text-white truncate">{{ $anime->title_english ?? $anime->title }}</h3>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>
    </section>
    @endif

    @if($genreSections)
    @foreach($genreSections as $section)
        @if(!empty($section['anime']) && $section['anime']->isNotEmpty())
        <section>
            <div class="flex items-center justify-between mb-5">
                <h2 class="text-xl font-semibold text-gray-900 dark:text-white">{{ $section['name'] }}</h2>
                <a href="{{ route('anime.genre', $section['slug']) }}" class="text-sm font-medium text-purple-600 dark:text-purple-400 hover:text-purple-700 dark:hover:text-purple-300 transition">
                    {{-- View All  --}}
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Next">
  <path d="M9 5l7 7-7 7"/>
</svg>

</a>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4">
                @foreach($section['anime'] as $anime)
                    <a href="{{ url('/anime/' . $anime->slug) }}" class="group">
                        <div class="relative aspect-[3/4] rounded-xl overflow-hidden bg-gray-200 dark:bg-gray-800 shadow-sm dark:shadow-none ring-1 ring-gray-200/60 dark:ring-gray-700/40 group-hover:ring-purple-400/50 dark:group-hover:ring-purple-500/50 transition {{ $anime->cover_image ? 'skeleton-shimmer' : '' }}">
                            @if($anime->cover_image)
                                <img src="{{ $anime->cover_thumbnail_url }}" srcset="{{ $anime->cover_thumbnail_url }} 1x, {{ $anime->cover_url }} 2x" alt="{{ $anime->title }}" class="w-full h-full object-cover opacity-0 group-hover:scale-[1.03] transition duration-300" loading="lazy" fetchpriority="low" decoding="async" onload="this.classList.remove('opacity-0'); this.parentElement.classList.remove('skeleton-shimmer')" onerror="this.style.display='none'; this.parentElement.classList.remove('skeleton-shimmer')">
                            @else
                                <div class="w-full h-full flex items-center justify-center text-gray-400 dark:text-gray-600 text-4xl font-bold">{{ substr($anime->title, 0, 1) }}</div>
                            @endif
                            <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black via-black/70 to-transparent p-3 pt-12">
                                <h3 class="text-sm font-medium text-white truncate">{{ $anime->title_english ?? $anime->title }}</h3>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
        @endif
    @endforeach
    @endif

    @if($upcoming->isNotEmpty())
    <section>
        <div class="flex items-center justify-between mb-5">
            <h2 class="text-xl font-semibold text-gray-900 dark:text-white">Upcoming</h2>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4">
            @foreach($upcoming as $anime)
                <a href="{{ url('/anime/' . $anime->slug) }}" class="group">
                    <div class="relative aspect-[3/4] rounded-xl overflow-hidden bg-gray-200 dark:bg-gray-800 shadow-sm dark:shadow-none ring-1 ring-gray-200/60 dark:ring-gray-700/40 group-hover:ring-purple-400/50 dark:group-hover:ring-purple-500/50 transition {{ $anime->cover_image ? 'skeleton-shimmer' : '' }}">
                        @if($anime->cover_image)
                            <img src="{{ $anime->cover_thumbnail_url }}" srcset="{{ $anime->cover_thumbnail_url }} 1x, {{ $anime->cover_url }} 2x" alt="{{ $anime->title }}" class="w-full h-full object-cover opacity-0 group-hover:scale-[1.03] transition duration-300" loading="lazy" fetchpriority="low" decoding="async" onload="this.classList.remove('opacity-0'); this.parentElement.classList.remove('skeleton-shimmer')" onerror="this.style.display='none'; this.parentElement.classList.remove('skeleton-shimmer')">
                        @else
                            <div class="w-full h-full flex items-center justify-center text-gray-400 dark:text-gray-600 text-4xl font-bold">{{ substr($anime->title, 0, 1) }}</div>
                        @endif
                        <span class="absolute top-2 left-2 bg-emerald-500/90 backdrop-blur-sm text-white text-[11px] px-2 py-0.5 rounded-md font-semibold">Upcoming</span>
                        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black via-black/70 to-transparent p-3 pt-12">
                            <h3 class="text-sm font-medium text-white truncate">{{ $anime->title_english ?? $anime->title }}</h3>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>
    </section>
    @endif

</div>

@push('scripts')
<script>
const heroData = @json($heroJson);
let currentSlide = 0;
let heroInterval;

function setHeroSlide(index) {
    currentSlide = index;
    const item = heroData[index];
    const bg = document.getElementById('hero-bg');
    const content = document.getElementById('hero-content');
    const dots = document.querySelectorAll('.hero-dot');

    if (bg) {
        const imgUrl = item.cover_image;
        bg.style.opacity = '0';
        bg.onload = () => {
            bg.style.opacity = '1';
            bg.onload = null;
        };
        bg.onerror = () => {
            bg.style.opacity = '1';
            bg.onerror = null;
        };
        bg.src = imgUrl;
    }

    if (content) {
        content.style.transition = 'opacity 0.6s';
        content.style.opacity = '0';
        setTimeout(() => {
            const watchBtn = content.querySelector('.hero-watch');
            const detailsBtn = content.querySelector('.hero-details');
            content.querySelector('h1').textContent = item.title;
            content.querySelector('p').textContent = item.synopsis;
            if (watchBtn) watchBtn.href = `/anime/${item.slug}`;
            if (detailsBtn) detailsBtn.href = `/anime/${item.slug}`;
            content.style.opacity = '1';
        }, 300);
    }

    dots.forEach((dot, i) => {
        dot.setAttribute('aria-pressed', String(i === index));
        const indicator = dot.querySelector('.hero-dot-indicator');
        indicator.className = i === index
            ? 'hero-dot-indicator h-1.5 rounded-full transition-all bg-purple-500 w-5'
            : 'hero-dot-indicator h-1.5 rounded-full transition-all bg-gray-400/60 dark:bg-white/30 hover:bg-gray-400 dark:hover:bg-white/50 w-1.5';
    });

    resetInterval();
}

function nextSlide() { setHeroSlide((currentSlide + 1) % heroData.length); }
function resetInterval() { clearInterval(heroInterval); heroInterval = setInterval(nextSlide, 5000); }

if (heroData.length > 0) {
    resetInterval();
}
</script>
@endpush

@endsection
