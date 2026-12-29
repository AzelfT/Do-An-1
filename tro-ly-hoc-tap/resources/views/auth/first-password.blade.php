<x-guest-layout>
    <h2 class="text-3xl font-bold">Đặt mật khẩu của bạn</h2>
    <p class="mb-7 mt-2 text-slate-500">Chào {{ auth()->user()->name }}. Bạn đang dùng mật khẩu tạm do quản trị viên cấp, hãy đổi sang mật khẩu riêng trước khi vào hệ thống.</p>

    <form method="POST" action="{{ route('password.first.update') }}" class="space-y-5">
        @csrf @method('PUT')
        <div>
            <x-input-label for="password" :value="__('New Password')" />
            <x-text-input id="password" class="w-full py-2.5" type="password" name="password" required minlength="8" autofocus autocomplete="new-password" />
            <p class="hint">Ít nhất 8 ký tự, có cả chữ và số.</p>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <x-text-input id="password_confirmation" class="w-full py-2.5" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" />
        </div>
        <x-primary-button class="w-full py-2.5">Đổi mật khẩu và tiếp tục</x-primary-button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="mt-5 text-center">@csrf<button class="link text-sm">Đăng xuất</button></form>
</x-guest-layout>
