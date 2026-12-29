<x-app-layout>
    <x-slot name="title">Tổng quan</x-slot>
    <x-page-header :title="'Chào '.$user->name"
                   :subtitle="$courses->isEmpty() ? null : 'Chọn quyển vở của môn bạn muốn học hôm nay.'">
        @if ($dailyLimit > 0)<span class="text-sm text-slate-500">Hôm nay còn <b class="font-semibold text-slate-800">{{ $remainingToday }}</b> trên {{ $dailyLimit }} lượt hỏi AI</span>@endif
    </x-page-header>
    <x-flash />

    @if ($courses->isEmpty())
        <section class="panel o-ly px-6 py-12 sm:px-12">
            <div class="max-w-lg rounded-lg bg-white/90">
                <h2 class="text-xl font-bold">Bạn chưa ở trong lớp nào</h2>
                <p class="mt-2 text-slate-600">Trợ lý chỉ trả lời từ tài liệu của lớp bạn học. Hãy nhập mã tham gia mà giảng viên đã gửi cho lớp.</p>
                <x-join-form class="mt-5" />
                <p class="hint">Không có mã? Hỏi giảng viên của môn, hoặc nhờ giảng viên thêm bạn bằng {{ $user->student_code ? 'MSSV '.$user->student_code : 'email '.$user->email }}.</p>
            </div>
        </section>
    @else
        <div class="grid gap-7 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($courses as $c)
                <x-notebook :course="$c" :rows="['Môn' => $c->name, 'Mã môn' => $c->code, 'Giảng viên' => $c->lecturers->pluck('name')->join(', ') ?: 'chưa phân công']">
                    <form method="POST" action="{{ route('conversations.store') }}" class="w-full">
                        @csrf
                        <input type="hidden" name="course_id" value="{{ $c->id }}">
                        <button class="w-full rounded-lg bg-white px-3.5 py-2 font-semibold text-slate-900 hover:bg-marker">Hỏi trợ lý</button>
                    </form>
                    <a href="{{ route('materials.index', $c) }}" class="underline-offset-4 hover:underline">{{ $c->ready_docs_count ? $c->ready_docs_count.' tài liệu' : 'Chưa có tài liệu' }}</a>
                    <a href="{{ route('quizzes.index', ['course_id' => $c->id]) }}" class="underline-offset-4 hover:underline">Trắc nghiệm</a>
                </x-notebook>
            @endforeach
            <section class="flex flex-col justify-center rounded-xl border-2 border-dashed border-slate-300 p-6">
                <h2 class="panel-title">Vào thêm lớp khác</h2>
                <p class="mb-3 mt-1 text-sm text-slate-500">Nhập mã tham gia giảng viên đã gửi.</p>
                <x-join-form />
            </section>
        </div>

        <div class="mt-12 grid gap-8 lg:grid-cols-[1.4fr_1fr]">
            <section>
                <div class="mb-3 flex items-baseline justify-between"><h2 class="text-lg font-semibold">Hỏi tiếp</h2><a href="{{ route('chat.index') }}" class="link text-sm">Mọi hội thoại</a></div>
                <ul class="panel divide-y divide-slate-100">
                    @forelse ($conversations as $conv)
                        <li><a href="{{ route('chat.show', $conv) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50">
                            <x-course-tag :course="$conv->course" />
                            <span class="min-w-0 flex-1 truncate font-medium text-slate-800">{{ $conv->title }}</span>
                            <span class="hidden shrink-0 text-[13px] text-slate-500 sm:inline">{{ $conv->updated_at->diffForHumans() }}</span>
                        </a></li>
                    @empty
                        <li><x-empty icon="chat" title="Chưa có hội thoại nào">Bấm “Hỏi trợ lý” trên một quyển vở để đặt câu hỏi đầu tiên.</x-empty></li>
                    @endforelse
                </ul>
                @if ($openQuizzes->isNotEmpty())
                    <h2 class="mb-3 mt-8 text-lg font-semibold">Bài trắc nghiệm chưa nộp</h2>
                    <ul class="panel divide-y divide-slate-100">
                        @foreach ($openQuizzes as $q)
                            <li><a href="{{ route('quizzes.show', $q) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50">
                                <x-course-tag :course="$q->course" />
                                <span class="min-w-0 flex-1 truncate font-medium text-slate-800">{{ $q->title }}</span>
                                <span class="shrink-0 text-[13px] text-slate-500">{{ $q->total_questions }} câu</span>
                            </a></li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <section>
                <div class="mb-3 flex items-baseline justify-between"><h2 class="text-lg font-semibold">Thông báo của lớp</h2><a href="{{ route('announcements.index') }}" class="link text-sm">Xem tất cả</a></div>
                <ul class="space-y-5 border-l-2 border-red-300 ps-5">
                    @forelse ($announcements as $a)
                        <li>
                            <h3 class="font-semibold">{{ $a->title }}</h3>
                            <p class="mt-1 line-clamp-3 text-sm text-slate-600">{{ $a->content }}</p>
                            <p class="mt-1.5 text-[13px] text-slate-500">{{ $a->course->code }}, {{ $a->author?->name ?? 'giảng viên' }}, {{ $a->created_at->diffForHumans() }}</p>
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">Lớp chưa có thông báo nào.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    @endif
</x-app-layout>
