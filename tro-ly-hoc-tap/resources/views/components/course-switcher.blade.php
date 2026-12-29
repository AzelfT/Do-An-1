{{-- Chọn môn để chuyển trang: <x-course-switcher :courses="$courses" :current="$course" route="documents.index" /> --}}
@props(['courses', 'current' => null, 'route'])
@if ($courses->count() > 1)
    <select data-go aria-label="Chọn môn" class="input max-w-[16rem]">
        @foreach ($courses as $c)
            <option value="{{ route($route, $c) }}" @selected($current?->id === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
        @endforeach
    </select>
@endif
