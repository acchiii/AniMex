@extends('layouts.admin')

@section('title', 'Episodes')
@section('page-title', 'Episodes: ' . ($anime->title_english ?: $anime->title))

@section('header-actions')
<div class="flex items-center gap-2">
    <a href="{{ route('admin.anime.index') }}" class="text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200 text-sm transition hidden">&larr; Back</a>
</div>
@endsection

@section('content')

{{-- Add Episode --}}
<div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl p-6 mb-6">
    <h3 class="font-medium text-gray-900 dark:text-gray-100 mb-4">Add Episode</h3>
    <form action="{{ route('admin.anime.episodes.store', $anime) }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-4">
            <div>
                <label class="block text-sm text-gray-600 dark:text-gray-400 mb-1">Number *</label>
                <input type="number" name="number" value="{{ old('number') }}" min="1" required class="w-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-600">
            </div>
            <div class="col-span-2">
                <label class="block text-sm text-gray-600 dark:text-gray-400 mb-1">Title</label>
                <input type="text" name="title" value="{{ old('title') }}" class="w-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-600">
            </div>
            <div>
                <label class="block text-sm text-gray-600 dark:text-gray-400 mb-1">Duration (sec)</label>
                <input type="number" name="duration" value="{{ old('duration') }}" min="0" class="w-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-600">
            </div>
        </div>
        <div class="flex flex-wrap gap-4 mb-4">
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_filler" value="1" {{ old('is_filler') ? 'checked' : '' }} class="rounded bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-purple-600 focus:ring-purple-600">
                <span class="text-sm text-gray-600 dark:text-gray-400">Filler</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_recap" value="1" {{ old('is_recap') ? 'checked' : '' }} class="rounded bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-purple-600 focus:ring-purple-600">
                <span class="text-sm text-gray-600 dark:text-gray-400">Recap</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_subbed" value="1" {{ old('is_subbed', true) ? 'checked' : '' }} class="rounded bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-purple-600 focus:ring-purple-600">
                <span class="text-sm text-gray-600 dark:text-gray-400">Subbed</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_dubbed" value="1" {{ old('is_dubbed') ? 'checked' : '' }} class="rounded bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-purple-600 focus:ring-purple-600">
                <span class="text-sm text-gray-600 dark:text-gray-400">Dubbed</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_premium_only" value="1" {{ old('is_premium_only') ? 'checked' : '' }} class="rounded bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-purple-600 focus:ring-purple-600">
                <span class="text-sm text-gray-600 dark:text-gray-400">Premium</span>
            </label>
        </div>
        <button type="submit" class="bg-purple-600 hover:bg-purple-700 px-4 py-2 rounded-lg text-sm font-medium transition">Add Episode</button>
    </form>
</div>

{{-- Episodes List --}}
<div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-800 flex items-center justify-between">
        <h3 class="font-medium text-gray-900 dark:text-gray-100">
            {{ $episodes->count() }} Episode{{ $episodes->count() !== 1 ? 's' : '' }}
        </h3>
        @if($anime->anilist_id)
            <div class="flex items-center gap-2">
                <span class="text-xs text-gray-500">AniList ID: {{ $anime->anilist_id }}</span>
                <form action="{{ route('admin.anime.fetch-episode-list', $anime) }}" method="POST" class="inline" onsubmit="return window.setPendingForm(this)">
                    @csrf
                    <button type="submit" class="text-xs bg-purple-600 hover:bg-purple-700 px-2.5 py-1.5 rounded-lg transition font-medium text-white hidden">
                        Fetch Episodes
                    </button>
                </form>
                <form action="{{ route('admin.anime.import-all-sources', $anime) }}" method="POST" class="inline" onsubmit="return confirm('Import one 720p-preferred source for episodes without sources? Click again if there are remaining episodes.') && window.setPendingForm(this)">
                    @csrf
                    <button type="submit" class="text-xs bg-green-600 hover:bg-green-700 px-2.5 py-1.5 rounded-lg transition font-medium text-white">
                        Import All Source
                    </button>
                </form>
            </div>
        @endif
    </div>

    <div class="divide-y divide-gray-200 dark:divide-gray-800">
        @forelse($episodes as $ep)
            <div id="episode-{{ $ep->id }}" class="px-5 py-3 scroll-mt-24">
                <div class="flex items-center gap-4">
                    <div class="w-10 h-10 bg-purple-600/10 rounded-lg flex items-center justify-center text-sm font-medium text-purple-600 dark:text-purple-300 flex-shrink-0">{{ $ep->number }}</div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ $ep->title ?: 'Episode ' . $ep->number }}</p>
                        <p class="text-xs text-gray-600 dark:text-gray-400">
                            @if($ep->duration){{ floor($ep->duration / 60) }}:{{ str_pad($ep->duration % 60, 2, '0', STR_PAD_LEFT) }}@endif
                            @if($ep->is_filler)<span class="ml-2 text-yellow-600 dark:text-yellow-400">Filler</span>@endif
                            @if($ep->is_recap)<span class="ml-2 text-gray-500 dark:text-gray-400">Recap</span>@endif
                            @if($ep->sources->isNotEmpty())
                                <span class="ml-2 text-green-600 dark:text-green-400">{{ $ep->sources->count() }} source(s)</span>
                            @else
                                <span class="ml-2 text-red-500">No sources</span>
                            @endif
                        </p>

                        {{-- Source list --}}
                        @if($ep->sources->isNotEmpty())
                            <div class="flex flex-wrap gap-1 mt-1">
                                @foreach($ep->sources as $source)
                                    <div class="flex items-center gap-1 bg-gray-100 dark:bg-gray-800 rounded px-1.5 py-0.5 text-xs">
                                        <span class="text-gray-700 dark:text-gray-300">{{ $source->quality }}</span>
                                        <span class="text-gray-400">|</span>
                                        <span class="text-gray-600 dark:text-gray-400">{{ $source->type }}</span>
                                        <span class="text-gray-400">|</span>
                                        <span class="text-gray-600 dark:text-gray-400">{{ $source->language }}</span>
                                        <form action="{{ route('admin.anime.episodes.sources.destroy', [$anime, $ep, $source]) }}" method="POST" class="inline" onsubmit="return confirm('Delete this source?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-500 hover:text-red-700 ml-1">&times;</button>
                                        </form>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div class="flex items-center gap-1 text-xs">
                        @if($ep->is_subbed)<span class="text-blue-700 dark:text-blue-400">SUB</span>@endif
                        @if($ep->is_dubbed)<span class="text-green-700 dark:text-green-400 ml-1">DUB</span>@endif
                    </div>
                    <div class="flex items-center gap-1">
                        @if($anime->anilist_id)
                            <form action="{{ route('admin.anime.episodes.import-sources', [$anime, $ep]) }}" method="POST" class="inline" onsubmit="return window.setPendingForm(this)">
                                @csrf
                                <button type="submit" class="text-xs bg-blue-600 hover:bg-blue-700 px-2.5 py-1.5 rounded-lg transition font-medium text-white">
                                    Import
                                </button>
                            </form>
                        @endif
                        <button onclick="toggleSourceForm({{ $ep->id }})" class="text-xs bg-gray-600 hover:bg-gray-700 px-2.5 py-1.5 rounded-lg transition font-medium text-white">
                            + Source
                        </button>
                    </div>
                </div>

                {{-- Add Source Form (hidden) --}}
                <div id="source-form-{{ $ep->id }}" class="hidden mt-3 pl-14">
                    <p class="text-xs text-gray-500 mb-2">For embed sources (recommended), set Type to "Embed" and enter the iframe URL. For direct MP4/HLS, add required headers.</p>
                    <form action="{{ route('admin.anime.episodes.sources.store', [$anime, $ep]) }}" method="POST" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <div>
                            <label class="block text-xs text-gray-500 mb-0.5">URL *</label>
                            <input type="url" name="url" placeholder="https://..." required class="w-72 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-purple-600">
                        </div>
                        <div>
                            <label class="block text-xs text-gray-500 mb-0.5">Quality</label>
                            <select name="quality" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-purple-600">
                                <option value="360p">360p</option>
                                <option value="480p">480p</option>
                                <option value="720p" selected>720p</option>
                                <option value="1080p">1080p</option>
                                <option value="4K">4K</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-500 mb-0.5">Type</label>
                            <select name="type" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-purple-600">
                                <option value="embed">Embed (recommended)</option>
                                <option value="mp4">MP4</option>
                                <option value="hls">HLS</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-500 mb-0.5">Lang</label>
                            <select name="language" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-purple-600">
                                <option value="sub">Sub</option>
                                <option value="dub">Dub</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-500 mb-0.5">Headers (JSON)</label>
                            <input type="text" name="headers" placeholder='{"Referer":"https://..."}' class="w-48 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-purple-600 font-mono">
                        </div>
                        <button type="submit" class="bg-purple-600 hover:bg-purple-700 px-3 py-1.5 rounded-lg text-xs font-medium transition text-white">Add</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="px-5 py-12 text-center text-gray-600 dark:text-gray-400 text-sm">No episodes yet. Add one above.</p>
        @endforelse
    </div>
</div>

@push('scripts')
<script>
function toggleSourceForm(episodeId) {
    const form = document.getElementById('source-form-' + episodeId);
    form.classList.toggle('hidden');
}
</script>
@endpush
@endsection
