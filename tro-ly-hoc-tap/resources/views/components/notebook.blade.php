{{-- Quyển vở của một môn; $rows là các dòng trên nhãn vở, slot là các nút trên bìa --}}
@props(['course', 'rows'])
<article {{ $attributes->merge(['class' => 'notebook flex flex-col gap-4 '.$course->cover()]) }}>
    <div class="nhan-vo flex-1">
        <dl>
            @foreach ($rows as $label => $value)
                <div><dt>{{ $label }}:</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm font-medium text-white">{{ $slot }}</div>
    @endif
</article>
