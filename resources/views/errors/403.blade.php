@extends('layouts.app')

@section('title', 'Access denied')

@section('content')
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="text-center py-16">
            <p class="text-gray-500 dark:text-gray-400 text-lg mb-6">You don't have permission to access this page.</p>
            <a href="{{ route('home') }}" class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-purple-600 text-white font-medium hover:bg-purple-700 transition">
                Go back to menu!
            </a>
        </div>
    </div>
@endsection
