@if (session('status'))
    <div role="status" class="mb-6 flex items-start gap-3 rounded-lg border border-accent-200 bg-accent-50 px-4 py-3 text-sm text-accent-700">
        <x-icon name="check" /> <span>{{ session('status') }}</span>
    </div>
@endif
@if ($errors->any())
    <div role="alert" class="mb-6 flex items-start gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
        <x-icon name="alert" />
        <div class="min-w-0 flex-1 space-y-1">
            @foreach ($errors->all() as $error)
                <p class="break-words">{{ $error }}</p>
            @endforeach
            @if (session('forceDelete'))
                <form method="POST" action="{{ session('forceDelete') }}" class="pt-1"
                      data-confirm="Xóa ngay cả khi AI Service chưa chạy? Dữ liệu tìm kiếm cũ sẽ còn sót lại trong kho vector." data-confirm-ok="Vẫn xóa">
                    @csrf @method('DELETE')
                    <input type="hidden" name="force" value="1">
                    <button class="font-semibold underline underline-offset-4">Vẫn xóa mà không cần AI Service</button>
                </form>
            @endif
        </div>
    </div>
@endif
