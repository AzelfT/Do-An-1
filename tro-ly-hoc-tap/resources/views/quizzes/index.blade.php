<x-app-layout>
    <x-slot name="title">Trắc nghiệm</x-slot>
    <x-page-header title="Trắc nghiệm ôn tập" subtitle="Trợ lý ra đề từ tài liệu của môn, chấm điểm và giải thích từng câu kèm nguồn." />
    <x-flash />

    @if ($courses->isEmpty())
        <div class="panel"><x-empty icon="quiz" title="Chưa có môn nào để ra đề">{{ auth()->user()->isStudent() ? 'Vào lớp bằng mã tham gia ở trang Tổng quan trước.' : 'Bạn chưa được phân công môn nào.' }}</x-empty></div>
    @else
        <div class="grid items-start gap-8 lg:grid-cols-[20rem_1fr]">
            <form method="POST" action="{{ route('quizzes.generate') }}" class="panel space-y-4 p-6" data-busy="Đang ra đề, đợi 10–30 giây...">
                @csrf
                <h2 class="panel-title">Tạo đề mới</h2>
                <div>
                    <label class="label" for="course_id">Môn học</label>
                    <select id="course_id" name="course_id" class="input w-full" required onchange="location.href='{{ route('quizzes.index') }}?course_id=' + this.value">
                        @foreach ($courses as $c)
                            <option value="{{ $c->id }}" @selected($selectedCourse?->id === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="document_id">Lấy câu hỏi từ</label>
                    <select id="document_id" name="document_id" class="input w-full">
                        <option value="">Tất cả tài liệu của môn</option>
                        @foreach ($documents as $d)
                            <option value="{{ $d->id }}" @selected((int) old('document_id', request('document_id')) === $d->id)>{{ \Illuminate\Support\Str::limit($d->original_name, 45) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label" for="num_questions">Số câu</label>
                        <select id="num_questions" name="num_questions" class="input w-full">
                            @foreach ([3, 5, 8, 10, 15] as $n)<option value="{{ $n }}" @selected((int) old('num_questions', 5) === $n)>{{ $n }} câu</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="difficulty">Độ khó</label>
                        <select id="difficulty" name="difficulty" class="input w-full">
                            @foreach (['easy' => 'Dễ', 'medium' => 'Trung bình', 'hard' => 'Khó'] as $k => $v)<option value="{{ $k }}" @selected(old('difficulty', 'medium') === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="label" for="topic">Chủ đề <span class="font-normal text-slate-500">(không bắt buộc)</span></label>
                    <input id="topic" name="topic" value="{{ old('topic') }}" maxlength="200" placeholder="So sánh Quick Sort và Merge Sort" class="input w-full">
                </div>
                <button class="btn-primary w-full" @disabled($documents->isEmpty())>Tạo đề</button>
                <p class="hint !mt-2">{{ $documents->isEmpty() ? 'Môn này chưa có tài liệu nên chưa ra đề được.' : 'Mỗi đề tính một lượt AI trong ngày. Làm lại đề cũ thì không tính.' }}</p>
            </form>

            <section class="min-w-0">
                <div class="mb-3 flex flex-wrap items-baseline justify-between gap-3">
                    <h2 class="text-lg font-semibold">{{ $showingAll ? 'Bài làm của sinh viên' : 'Đề của bạn' }}</h2>
                    @unless (auth()->user()->isStudent())
                        <a href="{{ route('quizzes.index', $showingAll ? [] : ['all' => 1]) }}" class="link text-sm">{{ $showingAll ? 'Xem đề của tôi' : 'Xem bài làm của sinh viên' }}</a>
                    @endunless
                </div>
                <ul class="panel divide-y divide-slate-100">
                    @forelse ($attempts as $a)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4">
                            <x-course-tag :course="$a->course" />
                            <div class="min-w-[12rem] flex-1">
                                <a href="{{ route('quizzes.show', $a) }}" class="font-medium text-slate-800 hover:text-brand-700">{{ $a->title }}</a>
                                <div class="text-[13px] text-slate-500">
                                    @if ($showingAll){{ $a->user->name }}{{ $a->user->student_code ? ' ('.$a->user->student_code.')' : '' }}, @endif
                                    {{ $a->total_questions }} câu, mức {{ ['easy' => 'dễ', 'medium' => 'trung bình', 'hard' => 'khó'][$a->difficulty] ?? $a->difficulty }}, {{ $a->created_at->format('d/m/Y H:i') }}
                                </div>
                            </div>
                            @if ($a->isCompleted())
                                <span class="text-right font-semibold tabular-nums {{ $a->percentage() >= 70 ? 'text-accent-700' : 'text-amber-700' }}">{{ $a->score }}/{{ $a->total_questions }}</span>
                            @else
                                <span class="badge bg-amber-100 text-amber-800">Chưa nộp</span>
                            @endif
                            @if ($a->user_id === auth()->id())
                                <form method="POST" action="{{ route('quizzes.destroy', $a) }}" data-confirm="Xóa đề “{{ $a->title }}” cùng kết quả?" data-confirm-ok="Xóa đề">
                                    @csrf @method('DELETE')
                                    <button class="btn-icon -me-2" title="Xóa đề" aria-label="Xóa đề {{ $a->title }}"><x-icon name="trash" /></button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li><x-empty icon="quiz" :title="$showingAll ? 'Sinh viên chưa làm bài nào' : 'Bạn chưa tạo đề nào'">{{ $showingAll ? '' : 'Chọn môn và số câu ở bên trái rồi bấm Tạo đề.' }}</x-empty></li>
                    @endforelse
                </ul>
                <div class="mt-4">{{ $attempts->links() }}</div>
            </section>
        </div>
    @endif
</x-app-layout>
