{{-- Tiêu đề trang trên nền gradient: <x-page-header title="..." subtitle="..." icon="path-d"> nút bên phải </x-page-header> --}}
@props(['title', 'subtitle' => null, 'icon' => null])
<div class="flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-4">
        @if ($icon)
            <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-white/15 ring-1 ring-white/20">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
            </span>
        @endif
        <div>
            <h1 class="text-2xl font-bold">{{ $title }}</h1>
            @if ($subtitle)<p class="text-sm text-brand-100">{{ $subtitle }}</p>@endif
        </div>
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex items-center gap-3">{{ $slot }}</div>
    @endif
</div>
