@props(['status'])

@if ($status)
    <div role="status" {{ $attributes->merge(['class' => 'rounded-lg border border-accent-200 bg-accent-50 px-4 py-3 text-sm text-accent-700']) }}>{{ $status }}</div>
@endif
