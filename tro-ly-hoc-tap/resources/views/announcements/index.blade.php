<x-app-layout>
    <x-slot name="title">Thông báo</x-slot>
    <x-slot name="header">
        <x-page-header title="Thông báo môn học" subtitle="Nhắc lịch ôn tập, tài liệu mới và lưu ý từ giảng viên"
                       icon="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2a2 2 0 0 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0" />
    </x-slot>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        <x-flash />

        @if ($teachableCourses->isNotEmpty())
            <form method="POST" action="{{ route('announcements.store') }}" class="card p-5 space-y-4">
                @csrf
                <div class="font-semibold text-gray-800">Đăng thông báo mới</div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <select name="course_id" required class="input">
                        @foreach ($teachableCourses as $c)
                            <option value="{{ $c->id }}">{{ $c->code }} – {{ $c->name }}</option>
                        @endforeach
                    </select>
                    <input name="title" required minlength="3" maxlength="200" placeholder="Tiêu đề thông báo *" class="input sm:col-span-2">
                </div>
                <textarea name="content" rows="3" required minlength="5" maxlength="4000" placeholder="Nội dung nhắc học, bài tập, tài liệu mới..." class="input w-full"></textarea>
                <div class="flex items-center justify-between">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                        <input type="checkbox" name="is_pinned" value="1" class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                        Ghim lên đầu danh sách
                    </label>
                    <button class="btn-primary">Đăng thông báo</button>
                </div>
            </form>
        @endif

        <form method="GET" action="{{ route('announcements.index') }}" class="flex items-center gap-2">
            <select name="course_id" class="input" onchange="this.form.submit()">
                <option value="">Tất cả môn học</option>
                @foreach ($courses as $c)
                    <option value="{{ $c->id }}" @selected($courseId === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
                @endforeach
            </select>
        </form>

        <div class="space-y-4">
            @forelse ($announcements as $a)
                <article class="card p-5 space-y-2 {{ $a->is_pinned ? 'ring-amber-300 bg-amber-50/40' : '' }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2 text-xs">
                            <span class="rounded bg-brand-600 px-2 py-0.5 font-bold text-white">{{ $a->course->code }}</span>
                            @if ($a->is_pinned)<span class="rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-amber-800">Đã ghim</span>@endif
                            <span class="text-gray-500">{{ $a->author?->name ?? 'Giảng viên' }} · {{ $a->created_at->format('d/m/Y H:i') }}</span>
                        </div>
                        @if (auth()->user()->teaches($a->course))
                            <div class="flex items-center gap-3 text-xs">
                                <form method="POST" action="{{ route('announcements.pin', $a) }}">
                                    @csrf @method('PATCH')
                                    <button class="font-medium text-amber-700 hover:underline">{{ $a->is_pinned ? 'Bỏ ghim' : 'Ghim' }}</button>
                                </form>
                                <form method="POST" action="{{ route('announcements.destroy', $a) }}" onsubmit="return confirm('Xóa thông báo này?')">
                                    @csrf @method('DELETE')
                                    <button class="font-medium text-red-600 hover:underline">Xóa</button>
                                </form>
                            </div>
                        @endif
                    </div>
                    <h3 class="text-base font-semibold text-gray-800">{{ $a->title }}</h3>
                    <p class="whitespace-pre-wrap text-sm text-gray-700">{{ $a->content }}</p>
                </article>
            @empty
                <div class="card p-10 text-center text-gray-400">Chưa có thông báo nào.</div>
            @endforelse
        </div>
        {{ $announcements->links() }}
    </div>
</x-app-layout>
