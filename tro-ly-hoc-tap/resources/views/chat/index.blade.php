<x-app-layout full>
    <x-slot name="title">Hỏi đáp</x-slot>
    @php($user = auth()->user())

    <div class="chat-shell relative flex h-[calc(100dvh-3.5rem)] lg:h-dvh" x-data="{ history: false }">
        {{-- Lịch sử hội thoại --}}
        <aside class="chat-history absolute inset-y-0 z-20 w-72 shrink-0 flex-col border-r border-slate-200 bg-white md:static md:flex" :class="history ? 'flex' : 'hidden md:flex'">
            <form method="POST" action="{{ route('conversations.store') }}" class="flex gap-2 border-b border-slate-200 p-3">
                @csrf
                <select name="course_id" class="input min-w-0 flex-1" required aria-label="Môn học" @disabled($courses->isEmpty())>
                    @forelse ($courses as $c)
                        <option value="{{ $c->id }}" @selected($current && $current->course_id === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
                    @empty
                        <option value="">Chưa có lớp</option>
                    @endforelse
                </select>
                <button class="btn-primary px-3" title="Hội thoại mới" aria-label="Hội thoại mới" @disabled($courses->isEmpty())><x-icon name="plus" /></button>
            </form>
            <form method="GET" action="{{ $current ? route('chat.show', $current) : route('chat.index') }}" class="relative px-3 pt-3">
                <x-icon name="search" class="absolute left-6 top-5 h-4 w-4 text-slate-400" />
                <input name="q" value="{{ $search }}" placeholder="Tìm hội thoại" aria-label="Tìm hội thoại" class="input w-full py-1.5 ps-9">
            </form>
            <nav aria-label="Lịch sử hội thoại" class="flex-1 space-y-0.5 overflow-y-auto p-3">
                @forelse ($conversations as $conv)
                    @php($active = $current && $current->id === $conv->id)
                    <a href="{{ route('chat.show', $conv) }}" @if ($active) aria-current="page" @endif class="block rounded-lg px-3 py-2 {{ $active ? 'bg-brand-50' : 'hover:bg-slate-50' }}">
                        <span @if ($active) id="conversation-active" @endif class="block truncate text-sm {{ $active ? 'font-semibold text-brand-800' : 'font-medium text-slate-700' }}">{{ $conv->title }}</span>
                        <span class="mt-1 flex items-center gap-2 text-xs text-slate-500"><x-course-tag :course="$conv->course" class="!py-0 !text-[11px]" /> {{ $conv->updated_at->diffForHumans() }}</span>
                    </a>
                @empty
                    <p class="px-3 py-6 text-center text-sm text-slate-500">{{ $search !== '' ? 'Không tìm thấy hội thoại nào.' : 'Các câu bạn đã hỏi sẽ nằm ở đây.' }}</p>
                @endforelse
            </nav>
            @if ($dailyLimit > 0)
                <div id="quota-badge" class="border-t border-slate-200 px-5 py-3 text-[13px] text-slate-500">Còn {{ $remainingToday }}/{{ $dailyLimit }} lượt hôm nay</div>
            @endif
        </aside>
        <div x-show="history" x-cloak @click="history = false" class="absolute inset-0 z-10 bg-brand-900/40 md:hidden"></div>

        {{-- Khung hỏi đáp --}}
        <section class="flex min-w-0 flex-1 flex-col bg-white">
            @if ($current)
                <header class="flex items-center gap-2 border-b border-slate-200 px-3 py-2 sm:px-5">
                    <button type="button" @click="history = true" class="btn-icon md:hidden" aria-label="Lịch sử hội thoại"><x-icon name="history" /></button>
                    <x-course-tag :course="$current->course" />
                    <form method="POST" action="{{ route('conversations.rename', $current) }}" class="min-w-0 flex-1">
                        @csrf @method('PATCH')
                        <input name="title" id="conversation-title" value="{{ $current->title }}" required maxlength="255" title="Bấm để đổi tên, Enter để lưu" aria-label="Tên hội thoại"
                               class="w-full truncate rounded-md border-0 bg-transparent px-2 py-1 font-semibold text-brand-900 hover:bg-slate-50">
                    </form>
                    <a href="{{ route('conversations.export', $current) }}" class="btn-icon" title="Tải hội thoại về (Markdown)" aria-label="Tải hội thoại về"><x-icon name="download" /></a>
                    <form method="POST" action="{{ route('conversations.destroy', $current) }}" data-confirm="Xóa hội thoại này? Các câu trả lời đã lưu vào sổ tay từ hội thoại cũng bị xóa." data-confirm-ok="Xóa hội thoại">
                        @csrf @method('DELETE')
                        <button class="btn-icon hover:!bg-red-50 hover:!text-red-700" title="Xóa hội thoại" aria-label="Xóa hội thoại"><x-icon name="trash" /></button>
                    </form>
                </header>

                <div id="messages" class="flex-1 overflow-y-auto px-4 py-6 sm:px-6">
                    <div class="mx-auto max-w-3xl space-y-7" data-thread>
                        @if (session('status') || $errors->any())<x-flash />@endif
                        @forelse ($current->messages as $m)
                            @if ($m->role === 'user')
                                <div class="ms-auto w-fit max-w-[85%] whitespace-pre-wrap break-words rounded-xl bg-brand-600 px-4 py-2.5 text-[15px] text-white">{{ $m->content }}</div>
                            @else
                                @php($srcs = $m->sources->map(fn ($s) => ['rank' => $s->rank, 'chunk_id' => $s->chunk_id, 'file' => $s->file_name, 'page' => $s->page, 'section' => $s->section, 'quote' => $s->quote])->values())
                                <div class="flex gap-3" data-answer>
                                    <x-bot-avatar />
                                    <div class="assistant-msg min-w-0 flex-1" data-message-id="{{ $m->id }}" data-rating="{{ $m->feedback?->rating }}"
                                         data-comment="{{ $m->feedback?->comment }}" data-answered="{{ $m->answered ? 1 : 0 }}"
                                         data-bookmarked="{{ in_array($m->id, $bookmarkedIds, true) ? 1 : 0 }}"
                                         data-sources="{{ $srcs->toJson(JSON_UNESCAPED_UNICODE) }}">
                                        <div class="md prose prose-slate max-w-none text-[15px]" data-raw="{{ $m->content }}"></div>
                                    </div>
                                </div>
                            @endif
                        @empty
                            <div id="empty-hint" class="py-8">
                                <h2 class="text-2xl font-bold">Bạn muốn hỏi gì về môn {{ $current->course->name }}?</h2>
                                <p class="mt-2 text-slate-500">Trợ lý chỉ trả lời từ tài liệu giảng viên đã tải lên và luôn chỉ ra đoạn được dùng.</p>
                                @if ($hasDocuments && $canAsk)
                                    <ul class="mt-6 divide-y divide-slate-200 border-y border-slate-200">
                                        @foreach (['Tóm tắt nội dung chính của môn học', 'Giải thích một khái niệm quan trọng trong chương 1', 'So sánh hai phương pháp được trình bày trong tài liệu', 'Cho ví dụ minh họa cho nội dung vừa học'] as $s)
                                            <li><button type="button" data-suggest="{{ $s }}" class="w-full px-1 py-3 text-left font-medium text-slate-700 hover:text-brand-700">{{ $s }}</button></li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforelse
                    </div>
                </div>

                @if (! $canAsk)
                    <div class="border-t border-slate-200 bg-slate-50 px-6 py-4 text-center text-sm text-slate-600">Bạn không còn trong lớp {{ $current->course->code }}. Bạn vẫn xem lại được hội thoại này nhưng không hỏi tiếp được.</div>
                @elseif (! $hasDocuments)
                    <div class="border-t border-slate-200 bg-slate-50 px-6 py-4 text-center text-sm text-slate-600">
                        Lớp {{ $current->course->code }} chưa có tài liệu nào nên trợ lý chưa trả lời được.
                        @if ($user->teaches($current->course)) <a href="{{ route('documents.index', $current->course) }}" class="link">Tải tài liệu lên</a>@else Hãy quay lại sau khi giảng viên tải tài liệu lên.@endif
                    </div>
                @else
                    <form id="ask-form" class="px-4 pb-4 sm:px-6" data-url="{{ route('messages.send', $current) }}">
                        <div class="mx-auto max-w-3xl">
                            <div class="flex items-end gap-2 rounded-xl border border-slate-300 bg-white p-2 focus-within:border-brand-500 focus-within:ring-1 focus-within:ring-brand-500">
                                <textarea id="question" rows="2" maxlength="2000" required aria-label="Câu hỏi" class="max-h-48 flex-1 resize-none border-0 bg-transparent text-[15px] focus:ring-0 focus-visible:ring-0 focus-visible:ring-offset-0" placeholder="Nhập câu hỏi, Enter để gửi"></textarea>
                                <button id="send-btn" class="btn-primary h-10 w-10 !px-0" title="Gửi" aria-label="Gửi câu hỏi"><x-icon name="send" /></button>
                                <button id="stop-btn" type="button" class="btn-light hidden h-10">Dừng</button>
                            </div>
                            <p class="mt-2 text-center text-xs text-slate-500">Câu trả lời do AI soạn từ tài liệu môn học. Hãy đối chiếu với đoạn trích trước khi dùng.</p>
                        </div>
                    </form>
                @endif
            @else
                <div class="flex-1 overflow-y-auto px-5 py-8 sm:px-10">
                    <div class="mx-auto max-w-4xl">
                        <x-flash />
                        <button type="button" @click="history = true" class="btn-light btn-sm mb-5 md:hidden"><x-icon name="history" class="h-4 w-4" /> Lịch sử hội thoại</button>
                        <h1 class="text-2xl font-bold sm:text-[28px]">Xin chào {{ $user->name }}, hôm nay hỏi môn nào?</h1>
                        @if ($courses->isEmpty())
                            <p class="mt-2 text-slate-600">Bạn chưa ở trong lớp nào nên chưa có tài liệu để hỏi.</p>
                            @if ($user->isStudent())<x-join-form class="mt-5 max-w-md" />@endif
                        @else
                            <div class="mt-8 grid gap-7 sm:grid-cols-2">
                                @foreach ($courses as $c)
                                    <x-notebook :course="$c" :rows="['Môn' => $c->name, 'Mã môn' => $c->code]">
                                        <form method="POST" action="{{ route('conversations.store') }}">
                                            @csrf
                                            <input type="hidden" name="course_id" value="{{ $c->id }}">
                                            <button class="rounded-lg bg-white px-3.5 py-1.5 font-semibold text-slate-900 hover:bg-marker">Bắt đầu hỏi</button>
                                        </form>
                                        <span>{{ $c->ready_docs_count ? $c->ready_docs_count.' tài liệu' : 'Chưa có tài liệu' }}</span>
                                    </x-notebook>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </section>

        {{-- Đoạn tài liệu gốc: cột bên phải, trên màn hình nhỏ thì trượt ra khi bấm trích dẫn --}}
        @if ($current)
            <aside id="source-panel" class="fixed inset-y-0 right-0 z-30 hidden w-[min(24rem,90vw)] flex-col border-l border-slate-200 bg-white shadow-2xl data-[open]:flex xl:static xl:w-[24rem] xl:shadow-none 2xl:flex" aria-label="Đoạn tài liệu gốc">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3">
                    <h2 class="panel-title">Đoạn tài liệu gốc</h2>
                    <button type="button" data-close-source class="btn-icon -my-1 2xl:hidden" aria-label="Đóng"><x-icon name="close" /></button>
                </div>
                <div id="source-body" class="o-ly flex-1 overflow-y-auto p-5 text-[15px] leading-7 text-slate-700">Bấm <span class="cite">[1]</span> trong câu trả lời để xem đúng đoạn giáo trình đã dùng, phần được trích sẽ tô dạ quang.</div>
            </aside>
        @endif
    </div>

    <script>
        window.CHAT = {
            csrf: '{{ csrf_token() }}',
            chunkUrl: '{{ url('/chunks') }}',
            messageUrl: '{{ url('/messages') }}',
            dailyLimit: {{ $dailyLimit }},
            botAvatar: @js(view('components.bot-avatar')->render()),
        };
    </script>
    @vite('resources/js/hoi-dap.js')
</x-app-layout>
