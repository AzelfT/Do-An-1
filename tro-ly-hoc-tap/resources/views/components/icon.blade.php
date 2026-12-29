{{-- <x-icon name="chat" class="h-5 w-5" /> --}}
@props(['name'])
@php
    $paths = [
        'home' => 'M4 11 12 4l8 7v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z',
        'chat' => 'M8 10h8M8 14h5m-9 6 3.5-3H19a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12z',
        'book' => 'M12 6.25C10.5 5 8 4.5 4 4.5v13c4 0 6.5.5 8 1.75m0-13c1.5-1.25 4-1.75 8-1.75v13c-4 0-6.5.5-8 1.75m0-13v13',
        'quiz' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-6 9 2 2 4-4',
        'bookmark' => 'M6 4h12v16l-6-3.5L6 20z',
        'bell' => 'M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2a2 2 0 0 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0',
        'file' => 'M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8zm0 0v5h5M9 13h6M9 17h4',
        'users' => 'M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm13 9v-1a4 4 0 0 0-3-3.87M16 4.13a3 3 0 0 1 0 5.74',
        'chart' => 'M4 20V10m6 10V4m6 16v-7m4 7H2',
        'course' => 'M4 19.5V5a2 2 0 0 1 2-2h12v16H6a2 2 0 0 0-2 2zm0 0A2 2 0 0 0 6 21.5h12M9 7h6',
        'settings' => 'M4 7h10m4 0h2M4 17h4m4 0h8M16 5v4M10 15v4',
        'menu' => 'M4 6h16M4 12h16M4 18h16',
        'close' => 'M6 6l12 12M18 6 6 18',
        'plus' => 'M12 5v14M5 12h14',
        'check' => 'm5 13 4 4L19 7',
        'alert' => 'M12 9v4m0 3.5v.5M10.3 4 2.6 17.5A2 2 0 0 0 4.3 20.5h15.4a2 2 0 0 0 1.7-3L13.7 4a2 2 0 0 0-3.4 0z',
        'download' => 'M12 4v11m0 0-4-4m4 4 4-4M4 18v2h16v-2',
        'upload' => 'M12 16V5m0 0L8 9m4-4 4 4M4 18v2h16v-2',
        'trash' => 'M4 7h16M10 11v6m4-6v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3',
        'send' => 'M12 19V5m0 0-6 6m6-6 6 6',
        'logout' => 'M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 16l-4-4m0 0 4-4m-4 4h10',
        'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-8 8a8 8 0 0 1 16 0',
        'search' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zm9 2-4-4',
        'pin' => 'M9 4h6l-1 6 3 3v2H7v-2l3-3zM12 15v5',
        'key' => 'M15 9a4 4 0 1 1-3.9 5L4 21v-3h3v-3h3l1.1-1.1A4 4 0 0 1 15 9z',
        'mail' => 'M3 7l9 6 9-6M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z',
        'history' => 'M12 7v5l3 2M4 12a8 8 0 1 0 2.5-5.8L4 8.5M4 4v4.5h4.5',
    ];
@endphp
<svg {{ $attributes->merge(['class' => 'h-5 w-5 shrink-0']) }} fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $paths[$name] }}"/></svg>
