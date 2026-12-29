{{-- Hiển thị sao: <x-stars :value="4" /> --}}
@props(['value' => 0])
<span {{ $attributes->merge(['class' => 'whitespace-nowrap']) }} role="img" aria-label="{{ $value }} trên 5 sao"><span class="text-amber-500">{{ str_repeat('★', (int) round($value)) }}</span><span class="text-slate-300">{{ str_repeat('★', 5 - (int) round($value)) }}</span></span>
