@extends('layouts.app')

@section('title', (request('search') ? 'Search: ' . request('search') . ' - AnimeHell' : 'Browse Anime - AnimeHell'))
@section('meta_description', request('search') ? 'Search results for "' . request('search') . '" on AnimeHell.' : 'Browse anime by genre, type, status, and year on AnimeHell.')
@section('meta_robots', request()->hasAny(['search','genre','type','status','year','sort','order','page']) ? 'noindex,follow' : 'index,follow')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
    <div class="flex items-center justify-between mb-8 gap-4 flex-wrap">
        <h1 class="text-2xl font-semibold text-gray-900 dark:text-white">@if(request('search'))Results for "{{ request('search') }}"@else Browse Anime @endif</h1>
        @if(request('search'))
            <a href="{{ route('anime.index') }}" class="text-sm text-gray-500 dark:text-gray-400 hover:text-purple-600 dark:hover:text-purple-400 transition">Clear search</a>
        @endif
    </div>

    @if($anime->isEmpty())
        <div class="text-center py-16">
            <p class="text-gray-500 dark:text-gray-400 text-lg">@if(request('search'))No results found for "{{ request('search') }}".@else No anime found.@endif</p>
        </div>
    @else
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
            @foreach($anime as $item)
                <a href="{{ url('/anime/' . $item->slug) }}" class="group">
                    <div class="relative aspect-[3/4] rounded-xl overflow-hidden bg-gray-200 dark:bg-gray-800 shadow-sm dark:shadow-none ring-1 ring-gray-200/60 dark:ring-gray-700/40 group-hover:ring-purple-400/50 dark:group-hover:ring-purple-500/50 transition">
                        @if($item->cover_image)
                            <img src="{{ str_starts_with($item->cover_image, 'http') ? $item->cover_image : asset('storage/' . $item->cover_image) }}" alt="{{ $item->title }}" class="w-full h-full object-cover group-hover:scale-[1.03] transition-transform duration-300" loading="lazy" decoding="async" onerror="this.style.display='none'">
                        @else
                            <div class="w-full h-full flex items-center justify-center text-gray-400 dark:text-gray-600 text-4xl font-bold">{{ substr($item->title, 0, 1) }}</div>
                        @endif
                        @if($item->status === 'ongoing')
                            <span class="absolute top-2 left-2 bg-emerald-500/90 backdrop-blur-sm text-white text-[11px] px-2 py-0.5 rounded-md font-semibold">Ongoing</span>
                        @elseif($item->status === 'completed')
                            <span class="absolute top-2 left-2 bg-blue-500/90 backdrop-blur-sm text-white text-[11px] px-2 py-0.5 rounded-md font-semibold">Completed</span>
                        @endif
                        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black via-black/70 to-transparent p-3 pt-12">
                            <h3 class="text-sm font-medium text-white truncate">{{ $item->title_english ?? $item->title }}</h3>
                            @if($item->score)
                                <p class="text-xs text-amber-400 mt-0.5 font-medium">★ {{ number_format($item->score, 1) }}</p>
                            @endif
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-8">
            {{ $anime->links() }}
        </div>
    @endif
</div>
@endsection
