<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' · ' : '' }}Trợ lý học tập ảo · VLUTE</title>
        <link rel="icon" type="image/png" href="{{ asset('images/logo-vlute.png') }}">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=be-vietnam-pro:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased text-gray-800">
        <div class="min-h-screen flex flex-col bg-slate-50">
            {{-- Dải thông tin trường --}}
            <div class="bg-brand-800 text-brand-100 text-xs">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-1.5 flex justify-between gap-4">
                    <span class="truncate">Trường Đại học Công nghệ Kỹ thuật Vĩnh Long · Khoa Công nghệ Thông tin</span>
                    <span class="hidden sm:inline">Hỏi đáp tài liệu môn học bằng RAG và mô hình ngôn ngữ lớn</span>
                </div>
            </div>

            @include('layouts.navigation')

            @isset($header)
                <header class="bg-gradient-to-r from-brand-700 via-brand-600 to-brand-500 text-white">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main class="flex-1">
                {{ $slot }}
            </main>

            <footer class="border-t bg-white">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-gray-500">
                    <div class="flex items-center gap-2">
                        <img src="{{ asset('images/logo-vlute.png') }}" alt="VLUTE" class="h-6 w-6">
                        <span>© {{ date('Y') }} Khoa Công nghệ Thông tin – VLUTE</span>
                    </div>
                    <span>Đồ án 1 · Trợ lý học tập ảo ứng dụng RAG và LLM</span>
                </div>
            </footer>
        </div>
    </body>
</html>
