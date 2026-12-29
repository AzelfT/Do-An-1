{{-- Màn hình trống: nói rõ vì sao trống và làm gì tiếp --}}
@props(['title', 'icon' => 'book'])
<div {{ $attributes->merge(['class' => 'px-6 py-12 text-center']) }}>
    <x-icon :name="$icon" class="mx-auto h-8 w-8 text-slate-300" />
    <h3 class="mt-3 font-semibold">{{ $title }}</h3>
    @if ($slot->isNotEmpty())<div class="mx-auto mt-1.5 max-w-md text-sm text-slate-500">{{ $slot }}</div>@endif
</div>
