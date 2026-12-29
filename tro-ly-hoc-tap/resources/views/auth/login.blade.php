<x-guest-layout>
    <h2 class="text-2xl font-bold text-gray-900">Đăng nhập</h2>
    <p class="mt-1 mb-6 text-sm text-gray-500">Đăng nhập bằng email đã đăng ký và mật khẩu.</p>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" placeholder="tencuaban@gmail.com" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex items-center justify-between">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-gray-300 text-brand-600 shadow-sm focus:ring-brand-500" name="remember">
                <span class="ms-2 text-sm text-gray-600">{{ __('Remember me') }}</span>
            </label>
            @if (Route::has('password.request'))
                <a class="text-sm font-medium text-brand-600 hover:text-brand-800" href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a>
            @endif
        </div>

        <x-primary-button class="w-full">{{ __('Log in') }}</x-primary-button>

        @if (Route::has('register'))
            <div class="relative py-1 text-center text-xs text-gray-400">
                <span class="relative z-10 bg-white px-2">hoặc</span>
                <span class="absolute inset-x-0 top-1/2 border-t border-gray-200"></span>
            </div>
            <a href="{{ route('register') }}" class="flex w-full items-center justify-center rounded-lg border border-brand-200 bg-brand-50 px-5 py-2.5 text-sm font-semibold text-brand-700 hover:bg-brand-100">
                Đăng ký tài khoản mới
            </a>
        @endif
    </form>
</x-guest-layout>
