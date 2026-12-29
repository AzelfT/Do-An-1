<x-app-layout>
    <x-slot name="title">Học liệu</x-slot>
    <x-slot name="header">
        <x-page-header title="Kho tài liệu học tập" subtitle="Xem, tải về giáo trình và tạo bản tóm tắt ôn tập bằng AI"
                       icon="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z">
            @if ($courses->isNotEmpty())
                <select onchange="location.href=this.value" class="rounded-lg border-0 bg-white/95 text-sm text-gray-800 focus:ring-2 focus:ring-white">
                    @foreach ($courses as $c)
                        <option value="{{ route('materials.index', $c) }}" @selected($course && $course->id === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
                    @endforeach
                </select>
            @endif
        </x-page-header>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-5"
         x-data="{ open: false, title: '', html: '', loading: false, error: '', docId: null,
                   async summarize(id, name, refresh = false) {
                       this.open = true; this.title = name; this.docId = id; this.loading = true; this.error = ''; this.html = '';
                       try {
                           const url = '{{ url('/materials') }}/' + id + '/summarize' + (refresh ? '?refresh=1' : '');
                           const res = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', Accept: 'application/json' } });
                           const data = await res.json().catch(() => ({}));
                           if (!res.ok) throw new Error(data.message || 'Không tạo được bản tóm tắt.');
                           this.html = data.summary;
                       } catch (e) { this.error = e.message; } finally { this.loading = false; }
                   } }">
        <x-flash />
        @if (! $course)
            <div class="card p-8 text-center text-gray-500">Bạn chưa được gán vào môn học nào.</div>
        @else
            <div class="flex flex-wrap items-center justify-between gap-3">
                <form method="GET" action="{{ route('materials.index', $course) }}" class="flex items-center gap-2">
                    <input name="q" value="{{ $search }}" placeholder="Tìm tên tài liệu hoặc chương..." class="input w-72">
                    <button class="btn-light">Tìm</button>
                    @if ($search !== '')
                        <a href="{{ route('materials.index', $course) }}" class="text-sm text-gray-500 hover:underline">Xóa lọc</a>
                    @endif
                </form>
                <div class="flex gap-2">
                    <a href="{{ route('quizzes.index', ['course_id' => $course->id]) }}" class="btn-light text-xs">Làm trắc nghiệm môn này</a>
                    <form method="POST" action="{{ route('conversations.store') }}">
                        @csrf
                        <input type="hidden" name="course_id" value="{{ $course->id }}">
                        <button class="btn-primary text-xs">Hỏi trợ lý môn {{ $course->code }}</button>
                    </form>
                </div>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                @forelse ($documents as $d)
                    <div class="card p-5 flex flex-col justify-between gap-4">
                        <div class="flex items-start gap-3">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-xs font-bold uppercase text-brand-700">{{ $d->file_type }}</span>
                            <div class="min-w-0">
                                <div class="font-semibold text-gray-800 break-words">{{ $d->original_name }}</div>
                                <div class="mt-0.5 text-xs text-gray-500">
                                    @if ($d->chapter)<span class="font-medium text-brand-600">{{ $d->chapter }}</span> · @endif
                                    {{ $d->num_chunks }} đoạn
                                    @if ($d->file_size > 0) · {{ number_format($d->file_size / 1024, 0, ',', '.') }} KB @endif
                                    · {{ $d->created_at->format('d/m/Y') }}
                                </div>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 border-t pt-3">
                            <a href="{{ route('documents.download', $d) }}" class="btn-light py-1.5 text-xs">Tải file gốc</a>
                            <button type="button" @click="summarize({{ $d->id }}, @js($d->original_name))" class="btn-primary py-1.5 text-xs">
                                {{ $d->summary ? 'Xem tóm tắt AI' : 'Tóm tắt bằng AI' }}
                            </button>
                            <a href="{{ route('quizzes.index', ['course_id' => $course->id, 'document_id' => $d->id]) }}" class="btn-light py-1.5 text-xs">Tạo trắc nghiệm</a>
                        </div>
                    </div>
                @empty
                    <div class="card md:col-span-2 p-10 text-center text-gray-400">Môn {{ $course->code }} chưa có tài liệu nào sẵn sàng.</div>
                @endforelse
            </div>

            {{-- Modal hiển thị tóm tắt AI --}}
            <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @keydown.escape.window="open = false">
                <div class="card max-h-[85vh] w-full max-w-3xl flex flex-col overflow-hidden" @click.away="open = false">
                    <div class="flex items-center justify-between border-b px-5 py-3">
                        <div class="min-w-0">
                            <div class="text-xs font-semibold uppercase tracking-wide text-brand-600">Tóm tắt AI</div>
                            <div class="truncate font-semibold text-gray-800" x-text="title"></div>
                        </div>
                        <button type="button" @click="open = false" class="rounded-lg p-1.5 text-gray-400 hover:bg-gray-100">✕</button>
                    </div>
                    <div class="flex-1 overflow-y-auto px-6 py-4 text-sm text-gray-700 whitespace-pre-wrap leading-relaxed">
                        <div x-show="loading" class="py-10 text-center text-gray-400">Đang tạo bản tóm tắt từ tài liệu...</div>
                        <div x-show="error" class="rounded-lg bg-red-50 px-4 py-3 text-red-700" x-text="error"></div>
                        <div x-show="!loading && !error" x-text="html"></div>
                    </div>
                    <div class="flex items-center justify-end gap-2 border-t bg-slate-50 px-5 py-3">
                        @if (auth()->user()->teaches($course))
                            <button type="button" @click="summarize(docId, title, true)" class="btn-light text-xs" :disabled="loading">Tạo lại bản mới</button>
                        @endif
                        <button type="button" @click="open = false" class="btn-primary text-xs">Đóng</button>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
