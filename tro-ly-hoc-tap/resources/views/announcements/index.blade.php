<x-app-layout>
    <x-slot name="title">Thông báo</x-slot>
    <x-page-header title="Thông báo" :subtitle="auth()->user()->isStudent() ? 'Nhắc lịch, tài liệu mới và lưu ý từ giảng viên các lớp của bạn.' : 'Sinh viên trong lớp thấy thông báo ở trang Tổng quan và trang này.'">
        @if ($courses->count() > 1)
            <form method="GET" action="{{ route('announcements.index') }}">
                <select name="course_id" class="input" onchange="this.form.submit()" aria-label="Lọc theo môn">
                    <option value="">Tất cả môn</option>
                    @foreach ($courses as $c)
                        <option value="{{ $c->id }}" @selected($courseId === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </x-page-header>
    <x-flash />

    <div class="grid items-start gap-8 {{ $teachableCourses->isNotEmpty() ? 'lg:grid-cols-[1.5fr_1fr]' : '' }}">
        <div class="max-w-3xl space-y-4 {{ $teachableCourses->isNotEmpty() ? 'order-2 lg:order-1' : '' }}">
            @forelse ($announcements as $a)
                <article class="panel border-l-4 px-6 py-5 {{ $a->is_pinned ? 'border-l-red-400' : 'border-l-slate-200' }}">
                    <div class="flex items-start justify-between gap-4">
                        <h2 class="text-lg font-semibold leading-snug">{{ $a->title }}</h2>
                        @if (auth()->user()->teaches($a->course))
                            <div class="-me-2 -mt-1 flex shrink-0">
                                <form method="POST" action="{{ route('announcements.pin', $a) }}">
                                    @csrf @method('PATCH')
                                    <button class="btn-icon {{ $a->is_pinned ? '!text-red-600' : '' }}" title="{{ $a->is_pinned ? 'Bỏ ghim' : 'Ghim lên đầu' }}" aria-label="{{ $a->is_pinned ? 'Bỏ ghim' : 'Ghim lên đầu' }}"><x-icon name="pin" /></button>
                                </form>
                                <form method="POST" action="{{ route('announcements.destroy', $a) }}" data-confirm="Xóa thông báo “{{ $a->title }}”?" data-confirm-ok="Xóa thông báo">
                                    @csrf @method('DELETE')
                                    <button class="btn-icon" title="Xóa" aria-label="Xóa thông báo"><x-icon name="trash" /></button>
                                </form>
                            </div>
                        @endif
                    </div>
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-[13px] text-slate-500"><x-course-tag :course="$a->course" /> {{ $a->author?->name ?? 'Giảng viên' }}, {{ $a->created_at->format('d/m/Y H:i') }}{{ $a->is_pinned ? ', đã ghim' : '' }}</p>
                    <p class="mt-3 whitespace-pre-wrap break-words text-[15px] leading-relaxed text-slate-700">{{ $a->content }}</p>
                </article>
            @empty
                <div class="panel"><x-empty icon="bell" title="Chưa có thông báo nào">{{ $teachableCourses->isNotEmpty() ? 'Đăng thông báo đầu tiên bằng biểu mẫu bên cạnh.' : 'Thông báo của giảng viên sẽ hiện ở đây.' }}</x-empty></div>
            @endforelse
            {{ $announcements->links() }}
        </div>

        @if ($teachableCourses->isNotEmpty())
            <form method="POST" action="{{ route('announcements.store') }}" class="panel order-1 space-y-4 p-6 lg:order-2" data-busy="Đang đăng...">
                @csrf
                <h2 class="panel-title">Đăng thông báo</h2>
                <div>
                    <label class="label" for="a-course">Lớp nhận</label>
                    <select id="a-course" name="course_id" required class="input w-full">
                        @foreach ($teachableCourses as $c)
                            <option value="{{ $c->id }}" @selected((int) old('course_id', $courseId) === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="a-title">Tiêu đề</label>
                    <input id="a-title" name="title" value="{{ old('title') }}" required minlength="3" maxlength="200" class="input w-full">
                </div>
                <div>
                    <label class="label" for="a-content">Nội dung</label>
                    <textarea id="a-content" name="content" rows="5" required minlength="5" maxlength="4000" class="input w-full">{{ old('content') }}</textarea>
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="is_pinned" value="1" @checked(old('is_pinned')) class="rounded border-slate-300 text-brand-600"> Ghim lên đầu</label>
                <button class="btn-primary w-full">Đăng thông báo</button>
            </form>
        @endif
    </div>
</x-app-layout>
