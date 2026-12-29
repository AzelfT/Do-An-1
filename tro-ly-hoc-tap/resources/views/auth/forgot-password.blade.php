<x-guest-layout>
    <h2 class="text-3xl font-bold">Quên mật khẩu</h2>
    <p class="mb-7 mt-2 text-slate-500">Nhập email tài khoản, hệ thống gửi liên kết đặt mật khẩu mới có hiệu lực 60 phút.</p>

    <x-auth-session-status class="mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5" data-busy="Đang gửi...">
        @csrf
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="w-full py-2.5" type="email" name="email" :value="old('email')" required autofocus maxlength="255" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <x-primary-button class="w-full py-2.5">{{ __('Email Password Reset Link') }}</x-primary-button>
    </form>
    <p class="mt-6 text-center text-sm text-slate-600">Không nhận được email? Nhờ quản trị viên cấp lại mật khẩu.<br><a href="{{ route('login') }}" class="link">Quay lại đăng nhập</a></p>
</x-guest-layout>
