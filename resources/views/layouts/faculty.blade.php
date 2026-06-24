<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }} Faculty</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="min-h-screen bg-gray-100">
            @include('layouts.navigation')

            @auth
                @php($roleNames = auth()->user()->roles()->pluck('name'))
                @if($roleNames->count() > 1)
                    <div class="bg-indigo-50 border-b border-indigo-100">
                        <div class="max-w-7xl mx-auto px-4 py-3 sm:px-6 lg:px-8 text-sm text-indigo-900">
                            <span class="font-semibold">Multiple role contexts available.</span>
                            <span>Role switching will be available in a later phase.</span>
                            <span class="ml-2">{{ $roleNames->implode(', ') }}</span>
                        </div>
                    </div>
                @endif
            @endauth

            <div class="bg-white border-b border-gray-200">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div class="flex h-12 items-center gap-6 text-sm font-medium">
                        @foreach(\App\Support\Faculty\FacultyNavigation::items() as $item)
                            <a href="{{ route($item['route']) }}" class="{{ \App\Support\Faculty\FacultyNavigation::isActive($item) ? 'text-indigo-700' : 'text-gray-600 hover:text-gray-900' }}">{{ $item['label'] }}</a>
                        @endforeach
                    </div>
                </div>
            </div>

            <header class="bg-white shadow-sm">
                <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                    @isset($header)
                        {{ $header }}
                    @else
                        <div class="space-y-1">
                            <div class="text-sm text-gray-500">Faculty</div>
                            <h1 class="text-2xl font-semibold text-gray-900">FLEXEE Faculty</h1>
                        </div>
                    @endisset
                </div>
            </header>

            <main>
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
