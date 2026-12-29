<x-guest-layout>
    <span class="grid h-12 w-12 place-items-center rounded-full bg-brand-50 text-brand-600"><x-icon name="mail" /></span>
    <h2 class="mt-4 text-3xl font-bold">Xác minh email</h2>
    <p class="mt-2 text-sm text-slate-600">
        Cảm ơn bạn đã đăng ký! Hệ thống vừa gửi liên kết xác minh tới
        <span class="font-semibold text-slate-800">{{ auth()->user()->email }}</span>.
        Hãy mở email và bấm <span class="font-semibold">Xác minh email</span> để bắt đầu sử dụng. Nhớ kiểm tra cả thư mục Spam.
    </p>

    @if (session('status') == 'verification-link-sent')
        <div class="mt-4 rounded-lg bg-accent-50 px-3 py-2 text-sm font-medium text-accent-700">Đã gửi lại liên kết xác minh mới.</div>
    @endif

    <x-input-error :messages="$errors->get('email')" class="mt-4" />

    <div class="mt-6 space-y-3">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <x-primary-button class="w-full py-2.5">Gửi lại email xác minh</x-primary-button>
        </form>
        <a href="{{ route('dashboard') }}" class="btn-light w-full justify-center py-2.5">Tôi đã xác minh, vào học</a>
        <form method="POST" action="{{ route('logout') }}" class="text-center">
            @csrf
            <button type="submit" class="link text-sm">Đăng xuất</button>
        </form>
    </div>
</x-guest-layout>
