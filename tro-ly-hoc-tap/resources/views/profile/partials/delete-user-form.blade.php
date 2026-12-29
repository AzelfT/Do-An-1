<section>
    <h2 class="panel-title">{{ __('Delete Account') }}</h2>
    <p class="mt-1 text-sm text-slate-600">Hội thoại, sổ tay và bài trắc nghiệm của bạn sẽ bị xóa vĩnh viễn, bạn cũng rời khỏi mọi lớp.</p>

    <button type="button" class="btn-light mt-4 !text-red-700" onclick="document.getElementById('delete-account').showModal()">{{ __('Delete Account') }}</button>

    <dialog id="delete-account" class="w-[min(28rem,calc(100vw-2rem))]" @if ($errors->userDeletion->isNotEmpty()) x-init="$el.showModal()" x-data @endif>
        <form method="post" action="{{ route('profile.destroy') }}" class="p-6">
            @csrf
            @method('delete')
            <h3 class="text-lg font-semibold">Xóa tài khoản của bạn?</h3>
            <p class="mt-1 text-sm text-slate-600">Không khôi phục lại được. Nhập mật khẩu để xác nhận.</p>
            <div class="mt-4">
                <x-input-label for="password" :value="__('Password')" />
                <x-text-input id="password" name="password" type="password" class="w-full" required autocomplete="current-password" />
                <x-input-error :messages="$errors->userDeletion->get('password')" class="mt-2" />
            </div>
            <div class="mt-6 flex justify-end gap-2">
                <x-secondary-button onclick="this.closest('dialog').close()">Không xóa</x-secondary-button>
                <x-danger-button>{{ __('Delete Account') }}</x-danger-button>
            </div>
        </form>
    </dialog>
</section>
