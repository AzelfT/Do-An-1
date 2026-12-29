<x-app-layout>
    <x-slot name="title">Học liệu</x-slot>
    <x-page-header title="Học liệu" :subtitle="$course ? 'Giáo trình và bài giảng của môn '.$course->name.'.' : null">
        <x-course-switcher :courses="$courses" :current="$course" route="materials.index" />
        @if ($course)
            <form method="POST" action="{{ route('conversations.store') }}">
                @csrf
                <input type="hidden" name="course_id" value="{{ $course->id }}">
                <button class="btn-primary">Hỏi trợ lý môn {{ $course->code }}</button>
            </form>
        @endif
    </x-page-header>
    <x-flash />

    @if (! $course)
        <div class="panel"><x-empty title="Bạn chưa ở trong lớp nào">Vào lớp bằng mã tham gia ở trang <a href="{{ route('dashboard') }}" class="link">Tổng quan</a> để xem tài liệu của môn.</x-empty></div>
    @else
        <div x-data="{ title: '', html: '', loading: false, error: '', docId: null,
                       async summarize(id, name, refresh = false) {
                           this.title = name; this.docId = id; this.loading = true; this.error = ''; this.html = '';
                           if (! this.$refs.box.open) this.$refs.box.showModal();
                           try {
                               const res = await fetch('{{ url('/materials') }}/' + id + '/summarize' + (refresh ? '?refresh=1' : ''),
                                   { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', Accept: 'application/json' } });
                               const data = await res.json().catch(() => ({}));
                               if (! res.ok) throw new Error(data.message || 'Không tạo được bản tóm tắt.');
                               this.html = await window.renderMarkdown(data.summary);
                           } catch (e) { this.error = e.message; } finally { this.loading = false; }
                       } }">
            <form method="GET" action="{{ route('materials.index', $course) }}" class="mb-4 flex items-center gap-2">
                <input name="q" value="{{ $search }}" placeholder="Tìm tên tài liệu hoặc chương" aria-label="Tìm tài liệu" class="input w-full max-w-sm">
                <button class="btn-light">Tìm</button>
                @if ($search !== '')<a href="{{ route('materials.index', $course) }}" class="link text-sm">Bỏ tìm</a>@endif
            </form>

            @forelse ($documents->groupBy(fn ($d) => $d->chapter ?: '') as $chapter => $list)
                <section class="mb-6">
                    <h2 class="mb-2 font-semibold">{{ $chapter !== '' ? $chapter : 'Tài liệu chung' }}</h2>
                    <ul class="panel divide-y divide-slate-100">
                        @foreach ($list as $d)
                            <li class="flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4">
                                <span class="flex h-11 w-9 shrink-0 items-end justify-center rounded-sm rounded-tr-xl border border-slate-300 bg-white pb-1 text-[10px] font-bold uppercase text-brand-700">{{ $d->file_type }}</span>
                                <div class="min-w-[12rem] flex-1">
                                    <div class="break-words font-medium text-slate-800">{{ $d->original_name }}</div>
                                    <div class="text-[13px] text-slate-500">Tải lên {{ $d->created_at->format('d/m/Y') }}{{ $d->file_size > 0 ? ', '.($d->file_size >= 1048576 ? number_format($d->file_size / 1048576, 1, ',', '.').' MB' : number_format(max(1, $d->file_size / 1024), 0, ',', '.').' KB') : '' }}</div>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <button type="button" @click="summarize({{ $d->id }}, @js($d->original_name))" class="btn-light btn-sm">{{ $d->summary ? 'Xem tóm tắt' : 'Tóm tắt bằng AI' }}</button>
                                    <a href="{{ route('quizzes.index', ['course_id' => $course->id, 'document_id' => $d->id]) }}" class="btn-light btn-sm">Tạo trắc nghiệm</a>
                                    <a href="{{ route('documents.download', $d) }}" class="btn-icon" title="Tải file gốc" aria-label="Tải {{ $d->original_name }}"><x-icon name="download" /></a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @empty
                <div class="panel"><x-empty :title="$search !== '' ? 'Không có tài liệu nào khớp “'.$search.'”' : 'Môn '.$course->code.' chưa có tài liệu'">{{ $search !== '' ? 'Thử từ khóa ngắn hơn hoặc tìm theo tên chương.' : 'Tài liệu sẽ hiện ở đây khi giảng viên tải lên.' }}</x-empty></div>
            @endforelse

            <dialog x-ref="box" class="w-[min(48rem,calc(100vw-2rem))]" @click.self="$refs.box.close()">
                <div class="flex max-h-[85vh] flex-col">
                    <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-4">
                        <div class="min-w-0"><h2 class="text-lg font-semibold">Tóm tắt</h2><p class="truncate text-sm text-slate-500" x-text="title"></p></div>
                        <button type="button" @click="$refs.box.close()" class="btn-icon" aria-label="Đóng"><x-icon name="close" /></button>
                    </div>
                    <div class="flex-1 overflow-y-auto px-6 py-5">
                        <div x-show="loading" class="flex items-center justify-center gap-3 py-14 text-slate-500"><span class="typing"><i></i><i></i><i></i></span> Đang đọc tài liệu, thường mất 5–20 giây</div>
                        <p x-show="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800" x-text="error"></p>
                        <div x-show="! loading && ! error" class="prose prose-slate prose-headings:text-brand-900 prose-h3:text-base max-w-none" x-html="html"></div>
                    </div>
                    <div class="flex items-center justify-between gap-3 border-t border-slate-200 px-6 py-3">
                        <p class="text-[13px] text-slate-500">Lần đầu tạo tóm tắt tính một lượt AI, xem lại thì không.</p>
                        @if (auth()->user()->teaches($course))<button type="button" @click="summarize(docId, title, true)" class="btn-light btn-sm" :disabled="loading">Tạo lại</button>@endif
                    </div>
                </div>
            </dialog>
        </div>
    @endif
</x-app-layout>
