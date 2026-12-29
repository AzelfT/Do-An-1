<x-app-layout>
    <x-slot name="title">Thống kê</x-slot>
    <x-slot name="header">
        <x-page-header :title="'Thống kê câu hỏi · '.$course->code" :subtitle="$course->name"
                       icon="M4 20V10m6 10V4m6 16v-7m4 7H2">
            <a href="{{ route('documents.index', $course) }}" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-medium ring-1 ring-white/30 hover:bg-white/25">← Tài liệu</a>
        </x-page-header>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        @php($goodRate = $ratings && $ratings->total ? round($ratings->good * 100 / $ratings->total) . '%' : '—')
        <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
            @foreach ([
                ['Tổng số câu hỏi', $totalQuestions, 'text-brand-700'],
                ['Chưa trả lời được (gần đây)', $unanswered->count(), 'text-amber-600'],
                ['Tỷ lệ đánh giá hữu ích', $goodRate, 'text-accent-600'],
                ['Thời gian trả lời TB', $avgLatency ? number_format($avgLatency / 1000, 1) . ' s' : '—', 'text-sky-600'],
            ] as [$label, $value, $color])
                <div class="card p-5">
                    <div class="text-sm text-gray-500">{{ $label }}</div>
                    <div class="mt-1 text-3xl font-bold {{ $color }}">{{ $value }}</div>
                </div>
            @endforeach
        </div>

        <div class="card p-5">
            <div class="mb-4 font-semibold text-gray-800">Số câu hỏi 14 ngày gần nhất</div>
            @php($max = max(1, $byDay->max() ?? 1))
            <div class="flex h-44 items-end gap-2">
                @for ($i = 13; $i >= 0; $i--)
                    @php($day = now()->subDays($i)->toDateString())
                    @php($n = $byDay[$day] ?? 0)
                    <div class="flex h-full flex-1 flex-col items-center justify-end">
                        <div class="text-xs text-gray-500">{{ $n ?: '' }}</div>
                        <div class="w-full rounded-t-md bg-gradient-to-t from-brand-600 to-brand-400" style="height: {{ $n / $max * 100 }}%"></div>
                        <div class="mt-1 text-[10px] text-gray-400">{{ \Illuminate\Support\Carbon::parse($day)->format('d/m') }}</div>
                    </div>
                @endfor
            </div>
        </div>

        <div class="grid gap-6 md:grid-cols-2">
            <div class="card p-5">
                <div class="mb-3 font-semibold text-gray-800">Câu hỏi được hỏi nhiều nhất</div>
                <ol class="space-y-2 text-sm text-gray-700">
                    @forelse ($top as $i => $t)
                        <li class="flex gap-3">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-700">{{ $i + 1 }}</span>
                            <span>{{ \Illuminate\Support\Str::limit($t->content, 120) }} <span class="text-gray-400">({{ $t->c }} lần)</span></span>
                        </li>
                    @empty
                        <li class="text-gray-400">Chưa có dữ liệu.</li>
                    @endforelse
                </ol>
            </div>
            <div class="card p-5">
                <div class="mb-3 font-semibold text-gray-800">Câu hỏi tài liệu chưa có thông tin</div>
                <p class="mb-3 text-xs text-gray-500">Gợi ý nội dung giảng viên nên bổ sung vào tài liệu môn học.</p>
                <ul class="space-y-2 text-sm text-gray-700">
                    @forelse ($unanswered as $u)
                        <li class="rounded-lg bg-amber-50 px-3 py-2">{{ \Illuminate\Support\Str::limit($u->rewritten_query, 120) }} <span class="text-gray-400">· {{ \Illuminate\Support\Carbon::parse($u->created_at)->format('d/m H:i') }}</span></li>
                    @empty
                        <li class="text-gray-400">Không có.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
