@extends('layouts.app')

@section('title', 'Go back to menu!')

@section('content')
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="text-center py-16">
            <a href="{{ route('home') }}" class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-purple-600 text-white font-medium hover:bg-purple-700 transition">
                Go back to menu!
            </a>
        </div>
    </div>
@endsection
