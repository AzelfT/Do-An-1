<x-app-layout>
    <x-slot name="title">Thống kê</x-slot>
    <x-slot name="header">
        <x-page-header :title="'Thống kê · '.$course->code" :subtitle="$course->name"
                       icon="M4 20V10m6 10V4m6 16v-7m4 7H2">
            @if ($courses->count() > 1)
                <select aria-label="Chọn môn" onchange="location.href=this.value" class="rounded-lg border-0 bg-white/95 text-sm text-gray-800 focus:ring-2 focus:ring-white">
                    @foreach ($courses as $c)
                        <option value="{{ route('analytics.show', $c) }}" @selected($c->id === $course->id)>{{ $c->code }} – {{ $c->name }}</option>
                    @endforeach
                </select>
            @endif
            <a href="{{ route('analytics.index') }}" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-medium ring-1 ring-white/30 hover:bg-white/25">Các môn</a>
        </x-page-header>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6">
            @foreach ([
                ['Câu hỏi', $totalQuestions, 'text-brand-700'],
                ['Chưa có thông tin', $unansweredCount, 'text-amber-600'],
                ['Điểm TB sao', $ratings['average'] ? number_format($ratings['average'], 1, ',').'/5' : '—', 'text-accent-600'],
                ['Thời gian TB', $avgLatency ? number_format($avgLatency / 1000, 1, ',', '.') . ' s' : '—', 'text-sky-600'],
                ['Token đã dùng', number_format($totalTokens, 0, ',', '.'), 'text-violet-600'],
                ['Trắc nghiệm TB', $avgQuizPct !== null ? $avgQuizPct.'% ('.$quizCount.')' : '—', 'text-brand-700'],
            ] as [$label, $value, $color])
                <div class="card p-4">
                    <div class="text-xs text-gray-500">{{ $label }}</div>
                    <div class="mt-1 text-2xl font-bold {{ $color }} tabular-nums">{{ $value }}</div>
                </div>
            @endforeach
        </div>

        {{-- Xuất báo cáo CSV --}}
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="text-gray-500 font-medium">Xuất báo cáo CSV:</span>
            <a href="{{ route('analytics.export', [$course, 'type' => 'reviews']) }}" class="btn-light py-1.5 text-xs">Đánh giá sao</a>
            <a href="{{ route('analytics.export', [$course, 'type' => 'unanswered']) }}" class="btn-light py-1.5 text-xs">Câu hỏi chưa trả lời được</a>
            <a href="{{ route('analytics.export', [$course, 'type' => 'students']) }}" class="btn-light py-1.5 text-xs">Hoạt động & điểm SV</a>
        </div>

        <div id="danh-gia" class="card grid gap-6 p-5 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <div class="font-semibold text-gray-800">Đánh giá của sinh viên</div>
                <div class="mb-3 mt-1 flex items-center gap-2 text-sm text-gray-500">
                    <x-stars :value="$ratings['average'] ?? 0" class="text-lg" /> {{ $ratings['total'] }} lượt đánh giá
                </div>
                <x-star-bars :stars="$ratings['stars']" :total="$ratings['total']" :course="$course" :active="$star" />
                <p class="mt-3 text-xs text-gray-500">Bấm vào một mức sao để xem các đánh giá ở mức đó.</p>
            </div>
            <div class="lg:col-span-3">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <span class="font-semibold text-gray-800">{{ $star ? "Các đánh giá {$star} sao" : 'Đánh giá gần đây' }}</span>
                    @if ($star)<a href="{{ route('analytics.show', $course) }}#danh-gia" class="text-sm font-medium text-brand-600 hover:underline">Xem tất cả</a>@endif
                </div>
                <ul class="divide-y text-sm">
                    @forelse ($reviews as $f)
                        @php $orig = $f->message?->parent?->content; @endphp
                        <li class="py-3 first:pt-0">
                            <div class="flex items-center justify-between gap-3">
                                <x-stars :value="$f->rating" />
                                <span class="text-xs text-gray-400">{{ \Illuminate\Support\Carbon::parse($f->created_at)->format('d/m/Y H:i') }}</span>
                            </div>
                            <div class="mt-1 font-medium text-gray-800">{{ \Illuminate\Support\Str::limit($orig ?? $f->message->rewritten_query ?? 'Câu hỏi không còn lưu', 160) }}</div>
                            @if ($orig && $f->message?->rewritten_query && trim($orig) !== trim($f->message->rewritten_query))
                                <div class="text-xs text-gray-400">Viết lại: {{ \Illuminate\Support\Str::limit($f->message->rewritten_query, 140) }}</div>
                            @endif
                            <div class="mt-0.5 text-gray-500">{{ \Illuminate\Support\Str::limit(strip_tags(\Illuminate\Support\Str::markdown($f->message->content, ['html_input' => 'strip'])), 180) }}</div>
                            @if ($f->comment)<div class="mt-1.5 rounded-lg bg-amber-50 px-3 py-2 text-gray-700">Góp ý: {{ $f->comment }}</div>@endif
                        </li>
                    @empty
                        <li class="py-3 text-gray-400">{{ $star ? "Chưa có đánh giá {$star} sao." : 'Chưa có đánh giá nào.' }}</li>
                    @endforelse
                </ul>
                <div class="mt-3">{{ $reviews->links() }}</div>
            </div>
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
                <div class="mb-3 font-semibold text-gray-800">Câu hỏi được hỏi nhiều nhất (đã chuẩn hóa)</div>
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
            <div id="chua-tra-loi" class="card p-5">
                <div class="mb-3 font-semibold text-gray-800">Câu hỏi tài liệu chưa có thông tin</div>
                <p class="mb-3 text-xs text-gray-500">Gợi ý nội dung giảng viên nên bổ sung vào tài liệu môn học.</p>
                <ul class="space-y-2 text-sm text-gray-700">
                    @forelse ($unanswered as $u)
                        <li class="rounded-lg bg-amber-50 px-3 py-2">
                            <div>{{ \Illuminate\Support\Str::limit($u->parent?->content ?? $u->rewritten_query, 140) }}</div>
                            <div class="text-xs text-gray-400">
                                @if ($u->parent?->content && $u->rewritten_query && trim($u->parent->content) !== trim($u->rewritten_query))
                                    Viết lại: {{ \Illuminate\Support\Str::limit($u->rewritten_query, 100) }} ·
                                @endif
                                {{ \Illuminate\Support\Carbon::parse($u->created_at)->format('d/m/Y H:i') }}
                            </div>
                        </li>
                    @empty
                        <li class="text-gray-400">Không có.</li>
                    @endforelse
                </ul>
                <div class="mt-3">{{ $unanswered->links() }}</div>
            </div>
        </div>
    </div>
</x-app-layout>
