@extends('layouts.app')

@section('title', 'Page expired')

@section('content')
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="text-center py-16">
            <p class="text-gray-500 dark:text-gray-400 text-lg mb-6">Your session expired. Please refresh and try again.</p>
            <div class="flex items-center justify-center gap-3">
                <button onclick="window.location.reload()" class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-purple-600 text-white font-medium hover:bg-purple-700 transition">
                    Refresh page
                </button>
                <a href="{{ route('home') }}" class="inline-flex items-center justify-center px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-200 font-medium hover:bg-gray-100 dark:hover:bg-gray-800 transition">
                    Go back to menu!
                </a>
            </div>
        </div>
    </div>
@endsection
