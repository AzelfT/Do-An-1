<!DOCTYPE html>
<html lang="vi">
    <head>
        @include('layouts.head', ['title' => $heading])
    </head>
    <body class="font-sans antialiased">
        <main class="o-ly flex min-h-screen items-center justify-center p-6">
            <div class="panel w-full max-w-lg p-8 sm:p-10">
                <p class="font-hand text-5xl text-red-600">{{ $code }}</p>
                <h1 class="mt-3 text-2xl font-bold">{{ $heading }}</h1>
                <p class="mt-2 text-slate-600">{{ $text }}</p>
                <div class="mt-7 flex gap-2">
                    <a href="{{ url('/dashboard') }}" class="btn-primary">Về trang Tổng quan</a>
                    <button type="button" class="btn-light" onclick="history.back()">Quay lại</button>
                </div>
            </div>
        </main>
    </body>
</html>
