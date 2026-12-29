<x-app-layout>
    <x-slot name="title">Trắc nghiệm ôn tập</x-slot>
    <x-slot name="header">
        <x-page-header title="Trắc nghiệm ôn tập AI" subtitle="Tự động tạo câu hỏi bám sát giáo trình, làm bài và xem giải thích kèm nguồn"
                       icon="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-6 9 2 2 4-4" />
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        <x-flash />

        @if ($courses->isEmpty())
            <div class="card p-8 text-center text-gray-500">Bạn chưa được gán vào môn học nào.</div>
        @else
            <form method="POST" action="{{ route('quizzes.generate') }}" class="card p-6 space-y-4">
                @csrf
                <div class="font-semibold text-gray-800">Tạo bộ câu hỏi trắc nghiệm mới</div>
                <div class="grid gap-4 md:grid-cols-12">
                    <div class="md:col-span-3">
                        <label class="label" for="course_id">Môn học *</label>
                        <select id="course_id" name="course_id" class="input w-full" required
                                onchange="location.href='{{ route('quizzes.index') }}?course_id=' + this.value">
                            @foreach ($courses as $c)
                                <option value="{{ $c->id }}" @selected($selectedCourse && $selectedCourse->id === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-3">
                        <label class="label" for="document_id">Tài liệu (tùy chọn)</label>
                        <select id="document_id" name="document_id" class="input w-full">
                            <option value="">Tất cả tài liệu trong môn</option>
                            @foreach ($documents as $d)
                                <option value="{{ $d->id }}" @selected((int) request('document_id') === $d->id)>{{ \Illuminate\Support\Str::limit($d->original_name, 45) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="label" for="num_questions">Số câu</label>
                        <select id="num_questions" name="num_questions" class="input w-full">
                            @foreach ([3, 5, 8, 10, 15] as $n)
                                <option value="{{ $n }}" @selected($n === 5)>{{ $n }} câu</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="label" for="difficulty">Độ khó</label>
                        <select id="difficulty" name="difficulty" class="input w-full">
                            <option value="easy">Dễ</option>
                            <option value="medium" selected>Trung bình</option>
                            <option value="hard">Khó</option>
                        </select>
                    </div>
                    <div class="md:col-span-2 flex items-end">
                        <button class="btn-primary w-full" @disabled($documents->isEmpty())>Tạo đề ôn tập</button>
                    </div>
                </div>
                <div>
                    <label class="label" for="topic">Chủ đề trọng tâm (không bắt buộc)</label>
                    <input id="topic" name="topic" maxlength="200" placeholder="VD: So sánh Quick Sort và Merge Sort" class="input w-full max-w-lg">
                </div>
                @if ($documents->isEmpty())
                    <p class="text-xs text-amber-700">Môn này chưa có tài liệu sẵn sàng để tạo câu hỏi trắc nghiệm.</p>
                @endif
            </form>

            <div class="flex items-center justify-between">
                <h2 class="text-lg font-semibold text-gray-800">{{ $showingAll ? 'Bài làm của sinh viên trong môn bạn dạy' : 'Lịch sử ôn tập của bạn' }}</h2>
                @if (auth()->user()->isLecturer() || auth()->user()->isAdmin())
                    <a href="{{ route('quizzes.index', $showingAll ? [] : ['all' => 1]) }}" class="text-sm font-medium text-brand-600 hover:underline">
                        {{ $showingAll ? 'Chỉ xem đề của tôi' : 'Xem tất cả bài làm sinh viên' }}
                    </a>
                @endif
            </div>

            <div class="card overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-3">Bộ câu hỏi</th>
                            <th class="px-4 py-3">Môn</th>
                            @if ($showingAll)<th class="px-4 py-3">Sinh viên</th>@endif
                            <th class="px-4 py-3">Độ khó</th>
                            <th class="px-4 py-3 text-right">Kết quả</th>
                            <th class="px-4 py-3">Ngày tạo</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse ($attempts as $a)
                            @php $diffLabel = ['easy' => 'Dễ', 'medium' => 'Trung bình', 'hard' => 'Khó'][$a->difficulty] ?? $a->difficulty; @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-medium text-gray-800">{{ $a->title }}</td>
                                <td class="px-4 py-3"><span class="rounded bg-brand-50 px-2 py-0.5 text-xs font-bold text-brand-700">{{ $a->course->code }}</span></td>
                                @if ($showingAll)
                                    <td class="px-4 py-3 text-gray-600">{{ $a->user->student_code ? "[{$a->user->student_code}] " : '' }}{{ $a->user->name }}</td>
                                @endif
                                <td class="px-4 py-3 text-gray-600">{{ $diffLabel }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    @if ($a->isCompleted())
                                        <span class="font-semibold {{ $a->percentage() >= 70 ? 'text-accent-700' : 'text-amber-700' }}">{{ $a->score }}/{{ $a->total_questions }} ({{ $a->percentage() }}%)</span>
                                    @else
                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Chưa nộp</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-gray-500 text-xs">{{ $a->created_at->format('d/m/Y H:i') }}</td>
                                <td class="px-5 py-3 text-right whitespace-nowrap space-x-3">
                                    <a href="{{ route('quizzes.show', $a) }}" class="font-medium text-brand-600 hover:underline">{{ $a->isCompleted() ? 'Xem lại' : 'Làm bài' }}</a>
                                    <a href="{{ route('quizzes.export', $a) }}" class="font-medium text-gray-600 hover:underline">Xuất MD</a>
                                    <form method="POST" action="{{ route('quizzes.destroy', $a) }}" class="inline" onsubmit="return confirm('Xóa bộ câu hỏi này?')">
                                        @csrf @method('DELETE')
                                        <button class="font-medium text-red-600 hover:underline">Xóa</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $showingAll ? 7 : 6 }}" class="px-5 py-10 text-center text-gray-400">Chưa có bộ câu hỏi trắc nghiệm nào.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $attempts->links() }}
        @endif
    </div>
</x-app-layout>
