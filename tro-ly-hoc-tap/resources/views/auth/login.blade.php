<x-guest-layout>
    <h2 class="text-3xl font-bold">Đăng nhập</h2>
    <p class="mb-8 mt-2 text-slate-500">Vào Trợ lý học tập ảo của khoa.</p>

    <x-auth-session-status class="mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="w-full py-2.5" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <div>
            <div class="flex items-baseline justify-between">
                <x-input-label for="password" :value="__('Password')" />
                <a class="link text-sm" href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a>
            </div>
            <x-text-input id="password" class="w-full py-2.5" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <label for="remember_me" class="flex items-center gap-2 text-sm text-slate-600">
            <input id="remember_me" type="checkbox" class="rounded border-slate-300 text-brand-600" name="remember"> {{ __('Remember me') }}
        </label>
        <x-primary-button class="w-full py-2.5">{{ __('Log in') }}</x-primary-button>
    </form>

    <div class="mt-8 border-t border-slate-200 pt-6 text-sm text-slate-600">
        <p>Bạn là sinh viên và giảng viên đã gửi mã lớp?</p>
        <a href="{{ route('register') }}" class="btn-light mt-3 w-full py-2.5">Đăng ký tài khoản mới</a>
    </div>
</x-guest-layout>
