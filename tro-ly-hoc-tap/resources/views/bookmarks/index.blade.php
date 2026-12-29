<x-app-layout>
    <x-slot name="title">Sổ tay ôn tập</x-slot>
    <x-slot name="header">
        <x-page-header title="Sổ tay ôn tập" subtitle="Các câu trả lời quan trọng bạn đã lưu từ Hỏi đáp, kèm ghi chú riêng"
                       icon="M5 5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16l-7-3.5L5 21V5z" />
    </x-slot>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-5">
        <x-flash />

        <form method="GET" action="{{ route('bookmarks.index') }}" class="flex flex-wrap items-center gap-3">
            <select name="course_id" class="input" onchange="this.form.submit()">
                <option value="">Tất cả môn học</option>
                @foreach ($courses as $c)
                    <option value="{{ $c->id }}" @selected($courseId === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
                @endforeach
            </select>
            <input name="q" value="{{ $search }}" placeholder="Tìm trong câu trả lời hoặc ghi chú..." class="input w-full max-w-sm">
            <button class="btn-light">Lọc</button>
            @if ($search !== '' || $courseId)
                <a href="{{ route('bookmarks.index') }}" class="text-sm text-gray-500 hover:underline">Xóa lọc</a>
            @endif
        </form>

        <div class="space-y-4">
            @forelse ($bookmarks as $b)
                @php $m = $b->message; @endphp
                <div class="card p-5 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2 text-xs">
                            <span class="rounded bg-brand-600 px-2 py-0.5 font-bold text-white">{{ $m->conversation->course->code }}</span>
                            <a href="{{ route('chat.show', $m->conversation_id) }}" class="font-medium text-brand-700 hover:underline">{{ $m->conversation->title }}</a>
                            <span class="text-gray-400">· Lưu {{ $b->created_at->format('d/m/Y H:i') }}</span>
                        </div>
                        <form method="POST" action="{{ route('bookmarks.destroy', $b) }}" onsubmit="return confirm('Xóa mục này khỏi sổ tay?')">
                            @csrf @method('DELETE')
                            <button class="text-xs font-medium text-red-600 hover:underline">Bỏ lưu</button>
                        </form>
                    </div>
                    @if ($m->parent?->content)
                        <div class="font-semibold text-gray-800">{{ $m->parent->content }}</div>
                    @endif
                    <div class="prose prose-sm max-w-none rounded-xl bg-slate-50 p-4 text-gray-700">{!! \Illuminate\Support\Str::markdown($m->content, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
                    <form method="POST" action="{{ route('bookmarks.update', $b) }}" class="flex flex-wrap items-center gap-2 pt-1">
                        @csrf @method('PATCH')
                        <input name="note" value="{{ $b->note }}" maxlength="1000" placeholder="Ghi chú cá nhân cho câu hỏi này..." class="input flex-1 min-w-[16rem] py-1.5 text-xs">
                        <button class="btn-light py-1.5 text-xs">Lưu ghi chú</button>
                    </form>
                </div>
            @empty
                <div class="card p-10 text-center text-gray-400">Chưa có mục nào trong sổ tay. Bấm nút <b>“Lưu vào sổ tay”</b> dưới mỗi câu trả lời trong trang Hỏi đáp để ghi nhớ kiến thức quan trọng.</div>
            @endforelse
        </div>
        {{ $bookmarks->links() }}
    </div>
</x-app-layout>
