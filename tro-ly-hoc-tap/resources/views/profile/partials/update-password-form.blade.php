<section>
    <h2 class="panel-title">{{ __('Update Password') }}</h2>

    <form method="post" action="{{ route('password.update') }}" class="mt-4 space-y-5">
        @csrf
        @method('put')

        @foreach ([['current_password', __('Current Password'), 'current-password'], ['password', __('New Password'), 'new-password'], ['password_confirmation', __('Confirm Password'), 'new-password']] as [$name, $label, $auto])
            <div>
                <x-input-label :for="'update_password_'.$name" :value="$label" />
                <x-text-input :id="'update_password_'.$name" :name="$name" type="password" class="w-full" :autocomplete="$auto" />
                <x-input-error :messages="$errors->updatePassword->get($name)" class="mt-2" />
            </div>
        @endforeach

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Update Password') }}</x-primary-button>
            @if (session('status') === 'password-updated')<p role="status" class="text-sm font-medium text-accent-700">Đã đổi mật khẩu.</p>@endif
        </div>
    </form>
</section>
