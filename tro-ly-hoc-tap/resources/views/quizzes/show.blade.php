<x-app-layout>
    <x-slot name="title">Trắc nghiệm</x-slot>
    @php
        $letters = ['A', 'B', 'C', 'D'];
        $done = $quiz->isCompleted();
        $isOwner = $quiz->user_id === auth()->id();
        $answers = $quiz->answers_json ?? [];
        $reveal = $done || auth()->user()->teaches($quiz->course);
    @endphp
    <div class="mx-auto max-w-3xl">
        <a href="{{ route('quizzes.index', ['course_id' => $quiz->course_id]) }}" class="link text-sm">Tất cả đề</a>
        <x-page-header class="mt-2" :title="$quiz->title" :subtitle="$quiz->course->name.', '.$quiz->total_questions.' câu'.($isOwner ? '' : ', bài của '.$quiz->user->name)">
            <a href="{{ route('quizzes.export', $quiz) }}" class="btn-light"><x-icon name="download" class="h-4 w-4" /> Tải đề về</a>
        </x-page-header>
        <x-flash />

        @if ($done)
            <section class="panel mb-6 flex flex-wrap items-center justify-between gap-5 p-6">
                <div class="flex items-center gap-5">
                    {{-- Điểm khoanh tròn như bài được chấm bằng bút đỏ --}}
                    <div class="flex h-24 w-24 shrink-0 -rotate-6 items-center justify-center rounded-[48%_52%_55%_45%] border-[3px] border-red-500 font-hand text-4xl text-red-600">{{ $quiz->score }}/{{ $quiz->total_questions }}</div>
                    <div>
                        <h2 class="text-lg font-semibold">Đúng {{ $quiz->score }} trên {{ $quiz->total_questions }} câu ({{ number_format($quiz->percentage(), 0) }}%)</h2>
                        <p class="text-sm text-slate-500">Nộp lúc {{ $quiz->completed_at->format('H:i, d/m/Y') }}. {{ $quiz->score < $quiz->total_questions ? 'Xem lại các câu sai ở dưới.' : 'Bạn đã nắm chắc phần này.' }}</p>
                    </div>
                </div>
                @if ($isOwner && auth()->user()->canAccessCourse($quiz->course))
                    <form method="POST" action="{{ route('quizzes.retake', $quiz) }}">@csrf<button class="btn-primary">Làm lại đề này</button></form>
                @endif
            </section>
        @endif

        <form method="POST" action="{{ route('quizzes.submit', $quiz) }}" class="space-y-5"
              x-data="{ total: {{ $quiz->total_questions }}, n: 0, count() { this.n = this.$root.querySelectorAll('input[type=radio]:checked').length } }" x-init="count()" @change="count()">
            @csrf
            @foreach ($quiz->questions_json ?? [] as $i => $q)
                @php
                    $correct = (int) ($q['correct_index'] ?? -1);
                    $chosen = isset($answers[$i]) ? (int) $answers[$i] : null;
                @endphp
                <fieldset class="panel p-6">
                    <legend class="sr-only">Câu {{ $i + 1 }}</legend>
                    <div class="flex gap-3">
                        <span class="shrink-0 font-semibold text-slate-500">Câu {{ $i + 1 }}</span>
                        <h3 class="font-semibold leading-snug">{{ $q['question'] }}</h3>
                    </div>
                    <div class="mt-4 space-y-2">
                        @foreach ($q['options'] ?? [] as $idx => $opt)
                            @php
                                $cls = match (true) {
                                    $done && $idx === $correct => 'border-accent-500 bg-accent-50 text-accent-700 font-medium',
                                    $done && $idx === $chosen => 'border-red-300 bg-red-50 text-red-800',
                                    default => 'border-slate-200 text-slate-700 '.($done || ! $isOwner ? '' : 'cursor-pointer hover:border-brand-300 has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50'),
                                };
                            @endphp
                            <label class="flex items-start gap-3 rounded-lg border px-4 py-3 text-[15px] {{ $cls }}">
                                <input type="radio" name="answers[{{ $i }}]" value="{{ $idx }}" @checked($chosen === $idx) @disabled($done || ! $isOwner) class="mt-1 text-brand-600">
                                <span class="min-w-0 break-words"><b class="me-1">{{ $letters[$idx] ?? '' }}.</b>{{ $opt }}@if ($done && $idx === $chosen && $chosen !== $correct) <span class="font-medium">(bạn chọn)</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                    @if ($reveal)
                        <div class="mt-4 border-t border-slate-200 pt-4 text-sm">
                            <p><b class="font-semibold text-slate-800">Đáp án {{ $letters[$correct] ?? 'chưa rõ' }}.</b> {{ $q['explanation'] ?? '' }}</p>
                            @if (! empty($q['source_file']))
                                <p class="mt-1 text-[13px] text-slate-500">Nguồn: {{ $q['source_file'] }}{{ ! empty($q['source_page']) ? ', trang '.$q['source_page'] : '' }}{{ ! empty($q['source_section']) ? ', '.$q['source_section'] : '' }}</p>
                            @endif
                        </div>
                    @endif
                </fieldset>
            @endforeach

            @if (! $done && $isOwner)
                <div class="sticky bottom-4 flex items-center justify-between gap-4 rounded-xl border border-slate-300 bg-white px-5 py-3 shadow-lg">
                    <span class="text-sm text-slate-600">Đã trả lời <b class="font-semibold text-slate-900" x-text="n">0</b> trên {{ $quiz->total_questions }} câu</span>
                    <button class="btn-primary" x-text="n < total ? 'Nộp bài khi chưa đủ câu' : 'Nộp bài'">Nộp bài</button>
                </div>
            @endif
        </form>
    </div>
</x-app-layout>
