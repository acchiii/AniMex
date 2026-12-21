@extends('layouts.app')

@section('title', 'My Favorites - AnimeHell')
@section('meta_robots', 'noindex,follow')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
    <h1 class="text-2xl font-semibold text-gray-900 dark:text-white mb-8">My Favorites</h1>

    @if($favorites->isEmpty())
        <div class="text-center py-16">
            <p class="text-gray-500 dark:text-gray-400 text-lg">You haven't added any anime to your favorites yet.</p>
            <a href="{{ route('anime.index') }}" class="inline-flex mt-5 rounded-lg bg-purple-600 px-4 py-2 text-sm font-medium text-white hover:bg-purple-700 transition">
                Browse anime
            </a>
        </div>
    @else
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
            @foreach($favorites as $favorite)
                @php($anime = $favorite->anime)
                <a href="{{ route('anime.show', $anime->slug) }}" class="group">
                    <div class="relative aspect-[3/4] rounded-xl overflow-hidden bg-gray-200 dark:bg-gray-800 shadow-sm dark:shadow-none ring-1 ring-gray-200/60 dark:ring-gray-700/40 group-hover:ring-purple-400/50 dark:group-hover:ring-purple-500/50 transition">
                        @if($anime->cover_image)
                            <img src="{{ $anime->cover_thumbnail_url }}" alt="{{ $anime->title }}" class="w-full h-full object-cover group-hover:scale-[1.03] transition-transform duration-300" loading="lazy" decoding="async" onerror="this.style.display='none'">
                        @else
                            <div class="w-full h-full flex items-center justify-center text-gray-400 dark:text-gray-600 text-4xl font-bold">{{ substr($anime->title, 0, 1) }}</div>
                        @endif
                        @if($anime->status === 'ongoing')
                            <span class="absolute top-2 left-2 bg-emerald-500/90 backdrop-blur-sm text-white text-[11px] px-2 py-0.5 rounded-md font-semibold">Ongoing</span>
                        @elseif($anime->status === 'completed')
                            <span class="absolute top-2 left-2 bg-blue-500/90 backdrop-blur-sm text-white text-[11px] px-2 py-0.5 rounded-md font-semibold">Completed</span>
                        @endif
                        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black via-black/70 to-transparent p-3 pt-12">
                            <h2 class="text-sm font-medium text-white truncate">{{ $anime->title_english ?? $anime->title }}</h2>
                            @if($anime->score)
                                <p class="text-xs text-amber-400 mt-0.5 font-medium">★ {{ number_format($anime->score, 1) }}</p>
                            @endif
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-8">
            {{ $favorites->links() }}
        </div>
    @endif
</div>
@endsection
