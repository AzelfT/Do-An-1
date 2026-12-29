<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Trợ lý học tập ảo · VLUTE</title>
        <link rel="icon" type="image/png" href="{{ asset('images/logo-vlute.png') }}">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=be-vietnam-pro:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="min-h-screen grid lg:grid-cols-2">
            {{-- Bên trái: giới thiệu trường và hệ thống --}}
            <aside class="relative hidden lg:flex flex-col justify-between overflow-hidden bg-gradient-to-br from-brand-800 via-brand-700 to-brand-600 p-12 text-white">
                <div class="absolute -right-24 -top-24 h-80 w-80 rounded-full bg-accent-500/20"></div>
                <div class="absolute -left-16 bottom-10 h-64 w-64 rounded-full bg-white/5"></div>

                <div class="relative flex items-center gap-4">
                    <img src="{{ asset('images/logo-vlute.png') }}" alt="Logo VLUTE" class="h-16 w-16 rounded-xl bg-white p-1.5">
                    <div>
                        <div class="text-sm font-semibold uppercase tracking-wide text-brand-100">Trường Đại học Công nghệ Kỹ thuật Vĩnh Long</div>
                        <div class="text-sm text-brand-200">Khoa Công nghệ Thông tin</div>
                    </div>
                </div>

                <div class="relative max-w-lg">
                    <h1 class="text-4xl font-bold leading-tight">Trợ lý học tập ảo</h1>
                    <p class="mt-4 text-lg text-brand-100">Đặt câu hỏi về giáo trình, bài giảng của môn học và nhận câu trả lời có trích dẫn nguồn ngay lập tức.</p>
                    <ul class="mt-8 space-y-4">
                        @foreach ([
                            ['Hỏi đáp mọi lúc', 'Trả lời bằng tiếng Việt dựa trên tài liệu của giảng viên.'],
                            ['Có trích dẫn nguồn', 'Bấm [1], [2] để xem đúng đoạn giáo trình gốc.'],
                            ['Theo từng môn học', 'Mỗi lớp chỉ tra cứu tài liệu của môn mình đang học.'],
                        ] as [$t, $d])
                            <li class="flex gap-3">
                                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-accent-500">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path d="m5 13 4 4L19 7"/></svg>
                                </span>
                                <span><span class="font-semibold">{{ $t }}</span><span class="block text-sm text-brand-200">{{ $d }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="relative text-xs text-brand-200">Đồ án 1 · Ứng dụng kỹ thuật RAG và mô hình ngôn ngữ lớn</div>
            </aside>

            {{-- Bên phải: form --}}
            <main class="flex flex-col items-center justify-center bg-slate-50 px-6 py-12">
                <div class="mb-8 text-center lg:hidden">
                    <img src="{{ asset('images/logo-vlute.png') }}" alt="Logo VLUTE" class="mx-auto h-20 w-20">
                    <div class="mt-3 text-xs font-semibold uppercase text-brand-700">Trường ĐH Công nghệ Kỹ thuật Vĩnh Long</div>
                    <h1 class="text-2xl font-bold text-brand-800">Trợ lý học tập ảo</h1>
                </div>
                <div class="w-full max-w-md rounded-2xl bg-white p-8 shadow-xl shadow-brand-900/5 ring-1 ring-gray-100">
                    {{ $slot }}
                </div>
            </main>
        </div>
    </body>
</html>
