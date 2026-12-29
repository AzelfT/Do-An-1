<x-app-layout>
    <x-slot name="title">Thống kê</x-slot>
    <a href="{{ route('analytics.index') }}" class="link text-sm">Tất cả môn</a>
    <x-page-header class="mt-2" :title="'Thống kê môn '.$course->code" :subtitle="$course->name.'. Chỉ tính lượt của sinh viên.'">
        <x-course-switcher :courses="$courses" :current="$course" route="analytics.show" />
        <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
            <button type="button" class="btn-light" @click="open = ! open" :aria-expanded="open"><x-icon name="download" class="h-4 w-4" /> Tải CSV</button>
            <div x-show="open" x-cloak class="absolute right-0 z-10 mt-1 w-64 rounded-lg border border-slate-200 bg-white py-1 text-sm shadow-lg">
                @foreach (['reviews' => 'Các lượt đánh giá sao', 'unanswered' => 'Câu chưa trả lời được', 'students' => 'Hoạt động và điểm sinh viên'] as $type => $label)
                    <a href="{{ route('analytics.export', [$course, 'type' => $type]) }}" class="block px-4 py-2 hover:bg-slate-50">{{ $label }}</a>
                @endforeach
            </div>
        </div>
    </x-page-header>

    <dl class="panel mb-8 grid grid-cols-2 gap-y-5 px-6 py-5 md:grid-cols-3 lg:grid-cols-5">
        @foreach ([
            ['Câu sinh viên đã hỏi', number_format($totalQuestions, 0, ',', '.')],
            ['Câu tài liệu chưa có', $unansweredCount],
            ['Thời gian trả lời TB', $avgLatency ? number_format($avgLatency / 1000, 1, ',', '.').' giây' : 'chưa có'],
            ['Điểm trắc nghiệm TB', $avgQuizPct !== null ? number_format($avgQuizPct, 0).'% ('.$quizCount.' bài)' : 'chưa có'],
            ['Token đã dùng', number_format($totalTokens, 0, ',', '.')],
        ] as [$label, $value])
            <div><dt class="text-[13px] text-slate-500">{{ $label }}</dt><dd class="mt-0.5 text-xl font-bold tabular-nums text-brand-900">{{ $value }}</dd></div>
        @endforeach
    </dl>

    <section id="danh-gia" class="panel mb-8 grid scroll-mt-20 gap-8 p-6 lg:grid-cols-[20rem_1fr]">
        <div>
            <h2 class="panel-title">Đánh giá của sinh viên</h2>
            <p class="mb-3 mt-1 flex items-center gap-2 text-sm text-slate-500"><x-stars :value="$ratings['average'] ?? 0" class="text-lg" /> {{ $ratings['average'] ? number_format($ratings['average'], 1, ',').'/5 từ ' : '' }}{{ $ratings['total'] }} lượt</p>
            <x-star-bars :stars="$ratings['stars']" :total="$ratings['total']" :course="$course" :active="$star" />
            <p class="hint">Bấm vào một mức sao để chỉ xem các đánh giá ở mức đó.</p>
        </div>
        <div class="min-w-0">
            <div class="mb-3 flex items-baseline justify-between gap-3">
                <h2 class="panel-title">{{ $star ? "Các đánh giá {$star} sao" : 'Đánh giá gần đây' }}</h2>
                @if ($star)<a href="{{ route('analytics.show', $course) }}#danh-gia" class="link text-sm">Xem mọi mức sao</a>@endif
            </div>
            <ul class="divide-y divide-slate-100 text-sm">
                @forelse ($reviews as $f)
                    @php($orig = $f->message?->parent?->content)
                    <li class="py-4 first:pt-0">
                        <div class="flex items-center justify-between gap-3"><x-stars :value="$f->rating" /><span class="text-[13px] text-slate-500">{{ \Illuminate\Support\Carbon::parse($f->created_at)->format('d/m/Y H:i') }}</span></div>
                        <p class="mt-1 font-medium text-slate-800">{{ \Illuminate\Support\Str::limit($orig ?? $f->message->rewritten_query ?? 'Câu hỏi không còn lưu', 160) }}</p>
                        <p class="mt-0.5 text-slate-500">{{ \Illuminate\Support\Str::limit(strip_tags(\Illuminate\Support\Str::markdown($f->message->content, ['html_input' => 'strip'])), 180) }}</p>
                        @if ($f->comment)<p class="mt-2 border-l-2 border-red-300 ps-3 text-slate-800">Góp ý: {{ $f->comment }}</p>@endif
                    </li>
                @empty
                    <li class="py-6 text-slate-500">{{ $star ? "Chưa có đánh giá {$star} sao." : 'Sinh viên chưa đánh giá câu trả lời nào.' }}</li>
                @endforelse
            </ul>
            <div class="mt-3">{{ $reviews->links() }}</div>
        </div>
    </section>

    <section class="panel mb-8 p-6">
        <h2 class="panel-title mb-5">Số câu hỏi trong 14 ngày qua</h2>
        @php($max = max(1, $byDay->max() ?? 1))
        <div class="flex h-40 items-end gap-1.5 sm:gap-2.5">
            @for ($i = 13; $i >= 0; $i--)
                @php($day = now()->subDays($i))
                @php($n = $byDay[$day->toDateString()] ?? 0)
                <div class="flex h-full min-w-0 flex-1 flex-col items-center justify-end" title="{{ $day->format('d/m/Y') }}: {{ $n }} câu">
                    <span class="mb-1 text-xs tabular-nums text-slate-600">{{ $n ?: '' }}</span>
                    <span class="w-full rounded-t {{ $n ? 'bg-brand-500' : 'bg-slate-200' }}" style="height: {{ $n ? max(3, $n / $max * 100) : 1 }}%"></span>
                    <span class="mt-1.5 whitespace-nowrap text-[11px] tabular-nums text-slate-500 {{ $i % 2 ? 'invisible sm:visible' : '' }}">{{ $day->format('d/m') }}</span>
                </div>
            @endfor
        </div>
    </section>

    <div class="grid gap-8 md:grid-cols-2">
        <section class="panel p-6">
            <h2 class="panel-title">Hỏi nhiều nhất</h2>
            <ol class="mt-3 divide-y divide-slate-100 text-sm">
                @forelse ($top as $t)
                    <li class="flex justify-between gap-4 py-2.5"><span class="text-slate-800">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::ucfirst($t->content), 120) }}</span><span class="shrink-0 tabular-nums text-slate-500">{{ $t->c }} lần</span></li>
                @empty
                    <li class="py-6 text-slate-500">Chưa có câu hỏi nào.</li>
                @endforelse
            </ol>
        </section>
        <section id="chua-tra-loi" class="panel scroll-mt-20 p-6">
            <h2 class="panel-title">Tài liệu chưa có thông tin</h2>
            <p class="mt-1 text-sm text-slate-500">Gợi ý phần nên bổ sung vào tài liệu của môn.</p>
            <ul class="mt-3 divide-y divide-slate-100 text-sm">
                @forelse ($unanswered as $u)
                    <li class="py-2.5"><span class="text-slate-800">{{ \Illuminate\Support\Str::limit($u->parent?->content ?? $u->rewritten_query, 140) }}</span><span class="block text-[13px] text-slate-500">{{ \Illuminate\Support\Carbon::parse($u->created_at)->format('d/m/Y H:i') }}</span></li>
                @empty
                    <li class="py-6 text-slate-500">Trợ lý trả lời được mọi câu đã hỏi.</li>
                @endforelse
            </ul>
            <div class="mt-3">{{ $unanswered->links() }}</div>
        </section>
    </div>
</x-app-layout>
