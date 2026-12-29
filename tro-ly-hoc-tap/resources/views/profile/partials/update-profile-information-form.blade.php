<section>
    <h2 class="panel-title">Thông tin cá nhân</h2>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-4 space-y-5">
        @csrf
        @method('patch')

        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" name="name" type="text" class="w-full" :value="old('name', $user->name)" required autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        @if ($user->isStudent())
            <div>
                <x-input-label for="student_code" value="Mã số sinh viên" />
                @if ($user->student_code)
                    <x-text-input id="student_code" type="text" class="w-full" :value="$user->student_code" disabled />
                    <p class="hint">Giảng viên nhận ra bạn bằng MSSV nên chỉ quản trị viên sửa được. Nếu sai, hãy báo quản trị viên.</p>
                @else
                    <x-text-input id="student_code" name="student_code" type="text" class="w-full uppercase" :value="old('student_code')" maxlength="30" placeholder="22004001" />
                    <p class="hint">Kiểm tra kỹ trước khi lưu, sau đó chỉ quản trị viên sửa được.</p>
                    <x-input-error class="mt-2" :messages="$errors->get('student_code')" />
                @endif
            </div>
        @endif

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" name="email" type="email" class="w-full" :value="old('email', $user->email)" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />
            @if (! $user->hasVerifiedEmail())
                <p class="hint">{{ __('Your email address is unverified.') }} <button form="send-verification" class="link">{{ __('Click here to re-send the verification email.') }}</button></p>
                @if (session('status') === 'verification-link-sent')<p class="mt-2 text-sm font-medium text-accent-700">{{ __('A new verification link has been sent to your email address.') }}</p>@endif
            @endif
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>
            @if (session('status') === 'profile-updated')<p role="status" class="text-sm font-medium text-accent-700">{{ __('Saved.') }}</p>@endif
        </div>
    </form>
</section>
