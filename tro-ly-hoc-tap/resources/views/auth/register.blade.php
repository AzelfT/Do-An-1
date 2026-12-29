<x-guest-layout>
    <h2 class="text-2xl font-bold text-gray-900">Đăng ký tài khoản</h2>
    <p class="mt-1 mb-6 text-sm text-gray-500">Email của bạn sẽ là tên đăng nhập. Sau khi đăng ký, hãy mở email để xác minh tài khoản.</p>

    <form method="POST" action="{{ route('register') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="name" value="Họ tên" />
            <x-text-input id="name" class="block mt-1 w-full" type="text" name="name" :value="old('name')" required minlength="2" maxlength="255" autofocus autocomplete="name" placeholder="Nguyễn Văn A" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="student_code" value="Mã số sinh viên (không bắt buộc)" />
            <x-text-input id="student_code" class="block mt-1 w-full uppercase" type="text" name="student_code" :value="old('student_code')" maxlength="30" pattern="[A-Za-z0-9_\-]+" placeholder="VD: 22004010" />
            <x-input-error :messages="$errors->get('student_code')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="email" value="Email (tên đăng nhập)" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required maxlength="255" autocomplete="username" placeholder="tencuaban@gmail.com" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required minlength="8" autocomplete="new-password"
                          pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" title="Ít nhất 8 ký tự, gồm cả chữ và số" />
            <p class="mt-1 text-xs text-gray-400">Ít nhất 8 ký tự, gồm cả chữ và số.</p>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <x-text-input id="password_confirmation" class="block mt-1 w-full" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <x-primary-button class="w-full">{{ __('Register') }}</x-primary-button>

        <p class="text-center text-sm text-gray-500">
            Đã có tài khoản?
            <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:text-brand-800">Đăng nhập</a>
        </p>
    </form>
</x-guest-layout>
