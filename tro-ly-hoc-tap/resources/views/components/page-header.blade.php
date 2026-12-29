{{-- <x-page-header title="..." subtitle="..."> nút bên phải </x-page-header> --}}
@props(['title', 'subtitle' => null])
<div {{ $attributes->merge(['class' => 'mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-4']) }}>
    <div class="min-w-0">
        <h1 class="text-2xl font-bold leading-tight sm:text-[28px]">{{ $title }}</h1>
        @if ($subtitle)<p class="mt-1.5 max-w-2xl text-[15px] text-slate-500">{{ $subtitle }}</p>@endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
