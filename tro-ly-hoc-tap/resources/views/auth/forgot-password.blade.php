<x-guest-layout>
    <h2 class="text-2xl font-bold text-gray-900">Quên mật khẩu</h2>
    <p class="mt-1 mb-6 text-sm text-gray-500">Nhập email tài khoản, hệ thống sẽ gửi liên kết để bạn đặt mật khẩu mới. Liên kết có hiệu lực 60 phút.</p>

    <x-auth-session-status class="mb-4 rounded-lg bg-accent-50 px-3 py-2" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus maxlength="255" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <x-primary-button class="w-full">{{ __('Email Password Reset Link') }}</x-primary-button>
        <div class="text-center">
            <a href="{{ route('login') }}" class="text-sm font-medium text-brand-600 hover:text-brand-800">← Quay lại đăng nhập</a>
        </div>
    </form>
</x-guest-layout>
