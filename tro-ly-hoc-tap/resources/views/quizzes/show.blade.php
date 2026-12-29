<x-app-layout>
    <x-slot name="title">{{ $quiz->title }}</x-slot>
    <x-slot name="header">
        <x-page-header :title="$quiz->title" :subtitle="$quiz->course->code.' – '.$quiz->course->name.' · '.$quiz->total_questions.' câu'"
                       icon="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2">
            <a href="{{ route('quizzes.export', $quiz) }}" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-medium ring-1 ring-white/30 hover:bg-white/25">Xuất Markdown</a>
            <a href="{{ route('quizzes.index') }}" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-medium ring-1 ring-white/30 hover:bg-white/25">Quay lại</a>
        </x-page-header>
    </x-slot>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-5">
        <x-flash />
        @php
            $letters = ['A', 'B', 'C', 'D'];
            $done = $quiz->isCompleted();
            $isOwner = $quiz->user_id === auth()->id();
            $answers = $quiz->answers_json ?? [];
        @endphp

        @if ($done)
            <div class="card p-5 flex flex-wrap items-center justify-between gap-4 {{ $quiz->percentage() >= 70 ? 'bg-accent-50 ring-accent-200' : 'bg-amber-50 ring-amber-200' }}">
                <div>
                    <div class="text-sm text-gray-600">Kết quả bài làm</div>
                    <div class="text-3xl font-bold {{ $quiz->percentage() >= 70 ? 'text-accent-700' : 'text-amber-700' }}">
                        {{ $quiz->score }}/{{ $quiz->total_questions }} câu đúng ({{ $quiz->percentage() }}%)
                    </div>
                </div>
                <div class="text-xs text-gray-500">Nộp lúc {{ $quiz->completed_at->format('d/m/Y H:i') }}</div>
            </div>
        @endif

        <form method="POST" action="{{ route('quizzes.submit', $quiz) }}" class="space-y-4">
            @csrf
            @foreach ($quiz->questions_json ?? [] as $i => $q)
                @php
                    $correct = (int) ($q['correct_index'] ?? -1);
                    $chosen = array_key_exists($i, $answers) && $answers[$i] !== null ? (int) $answers[$i] : null;
                @endphp
                <div class="card p-5 space-y-3">
                    <div class="font-semibold text-gray-800">Câu {{ $i + 1 }}: {{ $q['question'] }}</div>
                    <div class="space-y-2">
                        @foreach ($q['options'] ?? [] as $idx => $opt)
                            @php
                                $cls = 'border-gray-200 hover:bg-slate-50';
                                if ($done) {
                                    if ($idx === $correct) $cls = 'border-accent-400 bg-accent-50 text-accent-900 font-medium';
                                    elseif ($idx === $chosen && $chosen !== $correct) $cls = 'border-red-300 bg-red-50 text-red-800';
                                }
                            @endphp
                            <label class="flex items-start gap-3 rounded-xl border p-3 text-sm cursor-pointer {{ $cls }}">
                                <input type="radio" name="answers[{{ $i }}]" value="{{ $idx }}"
                                       @checked($chosen === $idx) @disabled($done || ! $isOwner)
                                       class="mt-0.5 text-brand-600 focus:ring-brand-500">
                                <span><b>{{ $letters[$idx] }}.</b> {{ $opt }}</span>
                            </label>
                        @endforeach
                    </div>
                    @if ($done || auth()->user()->teaches($quiz->course))
                        <div class="rounded-lg bg-slate-50 px-4 py-2.5 text-xs text-gray-700 space-y-1">
                            <div><b>Đáp án đúng: {{ $letters[$correct] ?? 'A' }}</b>{{ ! empty($q['explanation']) ? ' — '.$q['explanation'] : '' }}</div>
                            @if (! empty($q['source_file']))
                                <div class="text-gray-500">Nguồn: {{ $q['source_file'] }}{{ ! empty($q['source_page']) ? ', tr. '.$q['source_page'] : '' }}{{ ! empty($q['source_section']) ? ' · '.$q['source_section'] : '' }}</div>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach

            @if (! $done && $isOwner)
                <div class="flex justify-end">
                    <button class="btn-primary px-6 py-2.5">Nộp bài & chấm điểm</button>
                </div>
            @endif
        </form>
    </div>
</x-app-layout>
