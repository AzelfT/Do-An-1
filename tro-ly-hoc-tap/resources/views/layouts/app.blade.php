{{-- Khung trang sau đăng nhập. <x-app-layout full> cho trang chiếm trọn chiều cao màn hình (Hỏi đáp) --}}
<!DOCTYPE html>
<html lang="vi">
    <head>
        @include('layouts.head')
    </head>
    <body class="font-sans antialiased" x-data="{ menu: false }">
        <a href="#noi-dung" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Tới nội dung chính</a>
        <div class="flex min-h-screen lg:pl-60">
            @include('layouts.navigation')

            <div class="flex min-w-0 flex-1 flex-col">
                <div class="sticky top-0 z-20 flex h-14 items-center gap-3 bg-brand-800 px-4 text-white lg:hidden">
                    <button type="button" @click="menu = true" class="-ms-2 rounded-lg p-2 hover:bg-white/10" aria-label="Mở menu"><x-icon name="menu" class="h-6 w-6" /></button>
                    <span class="font-semibold">{{ $title ?? 'Trợ lý học tập ảo' }}</span>
                </div>
                <main id="noi-dung" class="flex-1 {{ $attributes->has('full') ? '' : 'mx-auto w-full max-w-6xl px-4 py-8 sm:px-8' }}">
                    {{ $slot }}
                </main>
            </div>
        </div>

        <dialog id="confirm-dialog" class="w-[min(26rem,calc(100vw-2rem))]" aria-labelledby="confirm-text">
            <div class="p-6">
                <p id="confirm-text" data-text class="text-[15px] font-medium text-slate-800"></p>
                <form method="dialog" class="mt-6 flex justify-end gap-2">
                    <button class="btn-light">Không</button>
                    <button type="button" data-ok class="btn-danger">Xóa</button>
                </form>
            </div>
        </dialog>
    </body>
</html>
