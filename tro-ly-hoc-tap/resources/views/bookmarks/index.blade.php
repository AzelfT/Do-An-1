<x-app-layout>
    <x-slot name="title">Sổ tay</x-slot>
    <x-page-header title="Sổ tay ôn tập" subtitle="Những câu trả lời bạn đã lưu khi hỏi trợ lý, kèm ghi chú của riêng bạn." />
    <x-flash />

    <form method="GET" action="{{ route('bookmarks.index') }}" class="mb-6 flex flex-wrap items-center gap-2">
        <select name="course_id" class="input" onchange="this.form.submit()" aria-label="Lọc theo môn">
            <option value="">Tất cả môn</option>
            @foreach ($courses as $c)
                <option value="{{ $c->id }}" @selected($courseId === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
            @endforeach
        </select>
        <input name="q" value="{{ $search }}" placeholder="Tìm trong câu trả lời, ghi chú" aria-label="Tìm trong sổ tay" class="input w-full max-w-xs">
        <button class="btn-light">Tìm</button>
        @if ($search !== '' || $courseId)<a href="{{ route('bookmarks.index') }}" class="link text-sm">Bỏ lọc</a>@endif
    </form>

    <div class="max-w-4xl space-y-6">
        @forelse ($bookmarks as $b)
            @php($m = $b->message)
            <article class="panel overflow-hidden">
                <div class="px-6 pb-5 pt-5">
                    <div class="flex items-start justify-between gap-4">
                        <h2 class="text-lg font-semibold leading-snug">{{ $m->parent?->content ?? $m->conversation->title }}</h2>
                        <form method="POST" action="{{ route('bookmarks.destroy', $b) }}" data-confirm="Bỏ câu trả lời này khỏi sổ tay? Ghi chú kèm theo cũng bị xóa." data-confirm-ok="Bỏ khỏi sổ tay">
                            @csrf @method('DELETE')
                            <button class="btn-icon -me-2 -mt-1" title="Bỏ khỏi sổ tay" aria-label="Bỏ khỏi sổ tay"><x-icon name="trash" /></button>
                        </form>
                    </div>
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-[13px] text-slate-500"><x-course-tag :course="$m->conversation->course" /> Lưu ngày {{ $b->created_at->format('d/m/Y') }} từ <a href="{{ route('chat.show', $m->conversation_id) }}" class="link">{{ $m->conversation->title }}</a></p>
                    <div class="prose prose-slate mt-4 max-w-none text-[15px]">{!! \Illuminate\Support\Str::markdown($m->content, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
                </div>
                <form method="POST" action="{{ route('bookmarks.update', $b) }}" class="o-ly flex flex-wrap items-center gap-2 border-t border-slate-200 px-6 py-4">
                    @csrf @method('PATCH')
                    <input name="note" value="{{ $b->note }}" maxlength="1000" placeholder="Viết ghi chú của bạn" aria-label="Ghi chú" class="input min-w-[14rem] flex-1">
                    <button class="btn-light">Lưu ghi chú</button>
                </form>
            </article>
        @empty
            <div class="panel"><x-empty icon="bookmark" :title="$search !== '' || $courseId ? 'Không có mục nào khớp bộ lọc' : 'Sổ tay còn trống'">{{ $search !== '' || $courseId ? 'Thử bỏ lọc hoặc tìm từ khác.' : 'Khi trợ lý trả lời đúng ý, bấm “Lưu vào sổ tay” dưới câu trả lời để ôn lại sau.' }}</x-empty></div>
        @endforelse
    </div>
    <div class="mt-6">{{ $bookmarks->links() }}</div>
</x-app-layout>
