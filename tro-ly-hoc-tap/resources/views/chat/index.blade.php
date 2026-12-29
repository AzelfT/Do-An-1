<x-app-layout>
    <x-slot name="title">Hỏi đáp</x-slot>
    @php
        $user = auth()->user();
        $initial = mb_strtoupper(mb_substr(trim(strrchr(' '.$user->name, ' ')), 0, 1));
        $palette = ['bg-brand-600', 'bg-accent-600', 'bg-sky-600', 'bg-amber-500', 'bg-rose-500', 'bg-violet-600'];
    @endphp

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <x-flash />
        <div class="grid grid-cols-1 md:grid-cols-12 gap-5" style="min-height: calc(100vh - 13rem)">

            {{-- Thanh bên trái: môn học + tìm kiếm + lịch sử hội thoại --}}
            <aside class="md:col-span-3 flex flex-col rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-100">
                <form method="POST" action="{{ route('conversations.store') }}" class="space-y-2">
                    @csrf
                    <label class="block text-xs font-semibold uppercase tracking-wide text-gray-500">Môn học</label>
                    <select name="course_id" class="w-full rounded-lg border-gray-300 text-sm focus:border-brand-500 focus:ring-brand-500" required>
                        @forelse ($courses as $c)
                            <option value="{{ $c->id }}" @selected($current && $current->course_id === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
                        @empty
                            <option value="">Bạn chưa được gán môn nào</option>
                        @endforelse
                    </select>
                    <button class="flex w-full items-center justify-center gap-2 rounded-lg bg-brand-600 py-2.5 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50" @disabled($courses->isEmpty())>
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                        Hội thoại mới
                    </button>
                </form>

                <div class="mt-5 flex items-center justify-between text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <span>Lịch sử hội thoại</span>
                    @if ($dailyLimit > 0)
                        <span id="quota-badge" class="rounded-full bg-brand-50 px-2 py-0.5 font-medium normal-case text-brand-700">Còn {{ $remainingToday }}/{{ $dailyLimit }} lượt</span>
                    @endif
                </div>
                <form method="GET" action="{{ $current ? route('chat.show', $current) : route('chat.index') }}" class="mt-2">
                    <input name="q" value="{{ $search }}" placeholder="Tìm hội thoại..." class="input w-full py-1.5 text-xs">
                </form>
                <nav class="mt-2 -mx-1 flex-1 space-y-1 overflow-y-auto">
                    @forelse ($conversations as $conv)
                        @php $active = $current && $current->id === $conv->id; @endphp
                        <a href="{{ route('chat.show', $conv) }}"
                           class="flex items-start gap-2 rounded-lg px-2 py-2 text-sm {{ $active ? 'bg-brand-50 ring-1 ring-brand-100' : 'hover:bg-gray-50' }}">
                            <span class="mt-0.5 rounded px-1.5 py-0.5 text-[10px] font-bold text-white {{ $palette[$conv->course_id % count($palette)] }}">{{ $conv->course->code }}</span>
                            <span class="min-w-0">
                                <span @if ($active) id="conversation-active" @endif class="block truncate {{ $active ? 'font-semibold text-brand-800' : 'text-gray-700' }}">{{ $conv->title }}</span>
                                <span class="block text-xs text-gray-400">{{ $conv->updated_at->diffForHumans() }}</span>
                            </span>
                        </a>
                    @empty
                        <p class="px-1 text-sm text-gray-400">{{ $search !== '' ? 'Không tìm thấy hội thoại.' : 'Chưa có hội thoại nào.' }}</p>
                    @endforelse
                </nav>
            </aside>

            {{-- Khung giữa --}}
            <section class="md:col-span-6 flex flex-col rounded-2xl bg-white shadow-sm ring-1 ring-gray-100">
                @if ($current)
                    <header class="flex items-center gap-2 border-b px-5 py-3">
                        <span class="rounded-md px-2 py-1 text-xs font-bold text-white {{ $palette[$current->course_id % count($palette)] }}">{{ $current->course->code }}</span>
                        <form method="POST" action="{{ route('conversations.rename', $current) }}" class="min-w-0 flex-1">
                            @csrf @method('PATCH')
                            <input name="title" id="conversation-title" value="{{ $current->title }}" required maxlength="255" title="Bấm để đổi tên, Enter để lưu"
                                   class="w-full truncate border-0 px-0 font-semibold text-gray-800 focus:ring-0">
                        </form>
                        <a href="{{ route('conversations.export', $current) }}" class="rounded-lg p-2 text-gray-400 hover:bg-brand-50 hover:text-brand-600" title="Xuất hội thoại Markdown">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M12 3v12m0 0-4-4m4 4 4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
                        </a>
                        <form method="POST" action="{{ route('conversations.destroy', $current) }}" onsubmit="return confirm('Xóa hội thoại này?')">
                            @csrf @method('DELETE')
                            <button class="rounded-lg p-2 text-gray-400 hover:bg-red-50 hover:text-red-600" title="Xóa hội thoại">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 7h16M10 11v6m4-6v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>
                            </button>
                        </form>
                    </header>

                    <div id="messages" class="flex-1 space-y-5 overflow-y-auto px-5 py-5">
                        @forelse ($current->messages as $m)
                            @if ($m->role === 'user')
                                <div class="flex justify-end gap-3">
                                    <div class="max-w-[80%] whitespace-pre-wrap rounded-2xl rounded-tr-sm bg-brand-600 px-4 py-2.5 text-white">{{ $m->content }}</div>
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-100 text-sm font-semibold text-brand-700">{{ $initial }}</span>
                                </div>
                            @else
                                @php
                                    $srcs = $m->sources->map(fn ($s) => [
                                        'rank' => $s->rank,
                                        'chunk_id' => $s->chunk_id,
                                        'file' => $s->file_name,
                                        'page' => $s->page,
                                        'section' => $s->section,
                                        'quote' => $s->quote,
                                    ])->values();
                                @endphp
                                <div class="flex gap-3">
                                    <x-bot-avatar />
                                    <div class="assistant-msg min-w-0 max-w-[90%]" data-message-id="{{ $m->id }}" data-rating="{{ $m->feedback?->rating }}"
                                         data-comment="{{ $m->feedback?->comment }}" data-answered="{{ $m->answered ? 1 : 0 }}"
                                         data-bookmarked="{{ in_array($m->id, $bookmarkedIds, true) ? 1 : 0 }}"
                                         data-sources="{{ $srcs->toJson(JSON_UNESCAPED_UNICODE) }}">
                                        <div class="md prose prose-sm max-w-none rounded-2xl rounded-tl-sm bg-slate-50 px-4 py-3 ring-1 ring-gray-100" data-raw="{{ $m->content }}"></div>
                                    </div>
                                </div>
                            @endif
                        @empty
                            <div id="empty-hint" class="flex h-full flex-col items-center justify-center text-center">
                                <img src="{{ asset('images/logo-vlute.png') }}" alt="" class="h-16 w-16 opacity-90">
                                <h3 class="mt-4 text-lg font-semibold text-gray-800">Bạn muốn hỏi gì về môn {{ $current->course->name }}?</h3>
                                <p class="mt-1 text-sm text-gray-500">Câu trả lời được lấy từ tài liệu giảng viên đã tải lên, kèm trích dẫn nguồn.</p>
                                <div class="mt-6 grid w-full max-w-lg gap-2 sm:grid-cols-2">
                                    @foreach (['Tóm tắt nội dung chính của môn học', 'Giải thích một khái niệm quan trọng trong chương 1', 'So sánh hai phương pháp được trình bày trong tài liệu', 'Cho ví dụ minh họa cho nội dung vừa học'] as $s)
                                        <button type="button" data-suggest="{{ $s }}" class="rounded-xl border border-gray-200 px-3 py-2.5 text-left text-sm text-gray-700 hover:border-brand-300 hover:bg-brand-50">{{ $s }}</button>
                                    @endforeach
                                </div>
                            </div>
                        @endforelse
                    </div>

                    <form id="ask-form" class="border-t p-3" data-url="{{ route('messages.send', $current) }}">
                        <div class="flex items-end gap-2 rounded-xl border border-gray-300 bg-white p-2 focus-within:border-brand-500 focus-within:ring-1 focus-within:ring-brand-500">
                            <textarea id="question" rows="2" maxlength="2000" required
                                      class="flex-1 resize-none border-0 text-sm focus:ring-0"
                                      placeholder="Nhập câu hỏi... (Enter để gửi, Shift+Enter xuống dòng)"></textarea>
                            <button id="send-btn" class="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-600 text-white hover:bg-brand-700" title="Gửi">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                            </button>
                            <button id="stop-btn" type="button" class="hidden h-10 rounded-lg bg-gray-200 px-3 text-sm font-medium" title="Dừng">Dừng</button>
                        </div>
                        <p class="mt-1.5 px-1 text-xs text-gray-400">Câu trả lời do AI tạo từ tài liệu môn học, hãy kiểm tra lại với tài liệu gốc.</p>
                    </form>
                @else
                    {{-- Màn hình chào: chọn môn để bắt đầu --}}
                    <div class="flex flex-1 flex-col p-6">
                        <div class="rounded-2xl bg-gradient-to-r from-brand-700 to-brand-500 p-6 text-white">
                            <div class="text-sm text-brand-100">Xin chào,</div>
                            <div class="text-2xl font-bold">{{ $user->name }}</div>
                            @if ($user->student_code)
                                <div class="mt-0.5 text-xs font-mono text-brand-100">MSSV: {{ $user->student_code }}</div>
                            @endif
                            <p class="mt-2 max-w-md text-sm text-brand-100">Chọn một môn học bên dưới để bắt đầu hỏi đáp, xem học liệu hoặc làm trắc nghiệm ôn tập.</p>
                        </div>
                        <div class="mt-5 grid gap-3 sm:grid-cols-2">
                            @forelse ($courses as $c)
                                <form method="POST" action="{{ route('conversations.store') }}">
                                    @csrf
                                    <input type="hidden" name="course_id" value="{{ $c->id }}">
                                    <button class="group flex w-full items-start gap-3 rounded-xl border border-gray-200 p-4 text-left transition hover:border-brand-300 hover:shadow-md">
                                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-xs font-bold text-white {{ $palette[$c->id % count($palette)] }}">{{ \Illuminate\Support\Str::limit($c->code, 5, '') }}</span>
                                        <span class="min-w-0">
                                            <span class="block font-semibold text-gray-800 group-hover:text-brand-700">{{ $c->name }}</span>
                                            <span class="block text-xs text-gray-500">{{ $c->ready_docs_count }} tài liệu sẵn sàng · Bấm để hỏi</span>
                                        </span>
                                    </button>
                                </form>
                            @empty
                                <p class="text-sm text-gray-500">Bạn chưa được gán vào môn học nào. Liên hệ quản trị viên hoặc giảng viên.</p>
                            @endforelse
                        </div>
                    </div>
                @endif
            </section>

            {{-- Khung phải: đoạn nguồn --}}
            <aside id="source-panel" class="md:col-span-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-100">
                <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <svg class="h-4 w-4 text-accent-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 6.25C10.5 5 8 4.5 4 4.5v13c4 0 6.5.5 8 1.75m0-13c1.5-1.25 4-1.75 8-1.75v13c-4 0-6.5.5-8 1.75m0-13v13"/></svg>
                    Đoạn tài liệu nguồn
                </div>
                <div id="source-body" class="mt-3 text-sm text-gray-500">Bấm vào trích dẫn [1], [2]… hoặc “Xem cả đoạn” dưới câu trả lời để xem đoạn giáo trình gốc tại đây.</div>
            </aside>
        </div>
    </div>

    <script>
        window.CHAT = {
            csrf: '{{ csrf_token() }}',
            chunkUrl: '{{ url('/chunks') }}',
            messageUrl: '{{ url('/messages') }}',
            dailyLimit: {{ $dailyLimit }},
            botAvatar: @js(view('components.bot-avatar')->render()),
            initial: @js($initial),
        };
    </script>
    @vite('resources/js/chat.js')
</x-app-layout>
