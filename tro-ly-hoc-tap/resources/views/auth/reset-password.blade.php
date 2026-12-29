<x-guest-layout>
    <h2 class="text-3xl font-bold">Đặt mật khẩu mới</h2>
    <p class="mb-7 mt-2 text-slate-500">Mật khẩu mới phải có ít nhất 8 ký tự.</p>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="w-full bg-slate-50 py-2.5" type="email" name="email" :value="old('email', $request->email)" required readonly autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" :value="__('New Password')" />
            <x-text-input id="password" class="w-full py-2.5" type="password" name="password" required minlength="8" autofocus autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <x-text-input id="password_confirmation" class="w-full py-2.5" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <x-primary-button class="w-full py-2.5">{{ __('Reset Password') }}</x-primary-button>
    </form>
</x-guest-layout>
