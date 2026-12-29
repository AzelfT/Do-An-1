<x-app-layout>
    <x-slot name="title">Thống kê</x-slot>
    <x-page-header title="Thống kê" :subtitle="auth()->user()->isAdmin() ? 'Tất cả môn học. Chỉ tính lượt hỏi và đánh giá của sinh viên.' : 'Các môn bạn dạy. Chỉ tính lượt hỏi và đánh giá của sinh viên.'" />

    <section class="panel mb-8 grid gap-8 p-6 md:grid-cols-[14rem_1fr]">
        <div>
            <h2 class="panel-title">Đánh giá câu trả lời</h2>
            <p class="mt-2 text-4xl font-bold tabular-nums text-brand-900">{{ $overall['average'] ? number_format($overall['average'], 1, ',') : 'Chưa có' }}@if ($overall['average'])<span class="text-lg font-medium text-slate-400"> / 5</span>@endif</p>
            <x-stars :value="$overall['average'] ?? 0" class="mt-1 block text-xl" />
            <p class="mt-1 text-sm text-slate-500">{{ $overall['total'] }} lượt đánh giá</p>
            <p class="mt-4 text-sm text-slate-500">Gemini đã dùng <b class="font-semibold text-slate-800">{{ number_format($totalTokens, 0, ',', '.') }}</b> token</p>
        </div>
        <div class="self-center"><x-star-bars :stars="$overall['stars']" :total="$overall['total']" /></div>
    </section>

    <div class="panel overflow-x-auto">
        <table class="tbl">
            <thead>
                <tr>
                    <th>Môn học</th><th class="num">Câu hỏi</th><th class="num">Token</th>
                    @foreach ([5, 4, 3, 2, 1] as $s)<th class="num">{{ $s }} <span class="text-amber-500">★</span></th>@endforeach
                    <th class="num">Lượt</th><th class="num">Trung bình</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td><a href="{{ route('analytics.show', $r['course']) }}" class="flex items-center gap-2.5 font-medium text-slate-800 hover:text-brand-700"><x-course-tag :course="$r['course']" /> {{ $r['course']->name }}</a></td>
                        <td class="num">{{ $r['questions'] }}</td>
                        <td class="num text-slate-500">{{ number_format($r['tokens'], 0, ',', '.') }}</td>
                        @foreach ($r['stars'] as $star => $n)
                            <td class="num">@if ($n)<a class="link" href="{{ route('analytics.show', [$r['course'], 'sao' => $star]) }}#danh-gia">{{ $n }}</a>@else<span class="text-slate-300">0</span>@endif</td>
                        @endforeach
                        <td class="num font-semibold">{{ $r['total'] }}</td>
                        <td class="num font-semibold">{{ $r['average'] ? number_format($r['average'], 1, ',') : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="10"><x-empty icon="chart" title="Chưa có môn học để thống kê" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-app-layout>
