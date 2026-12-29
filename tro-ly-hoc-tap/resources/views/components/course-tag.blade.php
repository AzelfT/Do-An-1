@props(['course'])
<span {{ $attributes->merge(['class' => 'course-tag '.$course->cover()]) }} title="{{ $course->name }}">{{ $course->code }}</span>
