<x-app-layout>
    <x-slot name="title">Thống kê</x-slot>
    <x-slot name="header">
        <x-page-header title="Thống kê đánh giá" :subtitle="auth()->user()->isAdmin() ? 'Tất cả môn học trong hệ thống' : 'Các môn bạn đang dạy'"
                       icon="M4 20V10m6 10V4m6 16v-7m4 7H2" />
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        <div class="card grid gap-6 p-6 md:grid-cols-4">
            <div class="flex flex-col justify-center">
                <div class="text-sm text-gray-500">Điểm trung bình</div>
                <div class="mt-1 text-4xl font-bold text-gray-800">{{ $overall['average'] ? number_format($overall['average'], 1, ',') : '—' }}<span class="text-lg font-medium text-gray-400">/5</span></div>
                <x-stars :value="$overall['average'] ?? 0" class="mt-1 text-xl" />
                <div class="mt-1 text-sm text-gray-500">{{ $overall['total'] }} lượt đánh giá</div>
            </div>
            <div class="md:col-span-2">
                <x-star-bars :stars="$overall['stars']" :total="$overall['total']" />
            </div>
            <div class="flex flex-col justify-center rounded-xl bg-slate-50 p-4 text-center">
                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Tổng token Gemini</div>
                <div class="mt-1 text-3xl font-bold text-brand-700 tabular-nums">{{ number_format($totalTokens, 0, ',', '.') }}</div>
                <div class="mt-1 text-xs text-gray-400">Tổng hợp toàn bộ môn đang quản lý</div>
            </div>
        </div>

        <div class="card overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-5 py-3">Môn học</th>
                        <th class="px-3 py-3 text-right">Câu hỏi</th>
                        <th class="px-3 py-3 text-right">Token</th>
                        @foreach ([5, 4, 3, 2, 1] as $s)
                            <th class="whitespace-nowrap px-3 py-3 text-right">{{ $s }} <span class="text-amber-500">★</span></th>
                        @endforeach
                        <th class="px-3 py-3 text-right">Tổng</th>
                        <th class="px-3 py-3 text-right">Trung bình</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($rows as $r)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3"><span class="font-semibold text-gray-800">{{ $r['course']->code }}</span> <span class="text-gray-500">{{ $r['course']->name }}</span></td>
                            <td class="px-3 py-3 text-right tabular-nums">{{ $r['questions'] }}</td>
                            <td class="px-3 py-3 text-right tabular-nums text-gray-500">{{ number_format($r['tokens'], 0, ',', '.') }}</td>
                            @foreach ($r['stars'] as $star => $n)
                                <td class="px-3 py-3 text-right tabular-nums">
                                    @if ($n)<a class="font-medium text-brand-600 hover:underline" href="{{ route('analytics.show', [$r['course'], 'sao' => $star]) }}#danh-gia">{{ $n }}</a>@else<span class="text-gray-300">0</span>@endif
                                </td>
                            @endforeach
                            <td class="px-3 py-3 text-right font-semibold tabular-nums">{{ $r['total'] }}</td>
                            <td class="px-3 py-3 text-right font-semibold tabular-nums">{{ $r['average'] ? number_format($r['average'], 1, ',') : '—' }}</td>
                            <td class="px-5 py-3 text-right"><a href="{{ route('analytics.show', $r['course']) }}" class="whitespace-nowrap font-medium text-brand-600 hover:underline">Xem chi tiết</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="px-5 py-10 text-center text-gray-400">Chưa có môn học nào để thống kê.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
