{{-- Số lượt đánh giá ở từng mức sao; có :course thì mỗi dòng bấm được để lọc danh sách --}}
@props(['stars', 'total', 'course' => null, 'active' => null])
<div class="space-y-1">
    @foreach ($stars as $star => $n)
        @php($tag = $course ? 'a' : 'div')
        <{{ $tag }} @if ($course) href="{{ route('analytics.show', $active === $star ? $course : [$course, 'sao' => $star]) }}#danh-gia" title="{{ $active === $star ? 'Bỏ lọc' : 'Xem các đánh giá '.$star.' sao' }}" @endif
            class="flex items-center gap-3 rounded-lg px-2 py-1.5 text-sm {{ $active === $star ? 'bg-amber-50 ring-1 ring-amber-300' : ($course ? 'hover:bg-slate-50' : '') }}">
            <span class="w-9 shrink-0 whitespace-nowrap font-medium text-slate-700">{{ $star }} <span class="text-amber-500">★</span></span>
            <span class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><span class="block h-full rounded-full bg-amber-400" style="width: {{ $total ? round($n * 100 / $total, 1) : 0 }}%"></span></span>
            <span class="w-24 shrink-0 text-right tabular-nums text-slate-500"><b class="font-semibold text-slate-800">{{ $n }}</b> lượt ({{ $total ? round($n * 100 / $total) : 0 }}%)</span>
        </{{ $tag }}>
    @endforeach
</div>
