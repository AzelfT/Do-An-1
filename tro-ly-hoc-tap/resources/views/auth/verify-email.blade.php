<x-guest-layout>
    <div class="flex h-14 w-14 items-center justify-center rounded-full bg-brand-50">
        <svg class="h-7 w-7 text-brand-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M3 7l9 6 9-6M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/></svg>
    </div>
    <h2 class="mt-4 text-2xl font-bold text-gray-900">Xác minh email</h2>
    <p class="mt-2 text-sm text-gray-600">
        Cảm ơn bạn đã đăng ký! Hệ thống vừa gửi liên kết xác minh tới
        <span class="font-semibold text-gray-800">{{ auth()->user()->email }}</span>.
        Hãy mở email và bấm <span class="font-semibold">Xác minh email</span> để bắt đầu sử dụng. Nhớ kiểm tra cả thư mục Spam.
    </p>

    @if (session('status') == 'verification-link-sent')
        <div class="mt-4 rounded-lg bg-accent-50 px-3 py-2 text-sm font-medium text-accent-700">Đã gửi lại liên kết xác minh mới.</div>
    @endif

    <div class="mt-6 space-y-3">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <x-primary-button class="w-full">Gửi lại email xác minh</x-primary-button>
        </form>
        <form method="POST" action="{{ route('logout') }}" class="text-center">
            @csrf
            <button type="submit" class="text-sm font-medium text-gray-500 hover:text-gray-800">Đăng xuất</button>
        </form>
    </div>
</x-guest-layout>
