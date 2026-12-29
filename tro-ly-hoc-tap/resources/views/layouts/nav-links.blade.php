{{-- Menu theo vai trò; $component = 'nav-link' (desktop) hoặc 'responsive-nav-link' (điện thoại) --}}
@php
$user = Auth::user();
$isTeacher = $user->isLecturer() || $user->isAdmin();
$links = array_filter([
    ['chat.index', 'chat.*', 'Hỏi đáp', 'M8 10h8M8 14h5m-9 6 3.5-3H19a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12z', true],
    ['materials.index', 'materials.*', 'Học liệu', 'M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z', ! $isTeacher],
    ['documents.index', 'documents.*', 'Tài liệu', 'M12 6.25C10.5 5 8 4.5 4 4.5v13c4 0 6.5.5 8 1.75m0-13c1.5-1.25 4-1.75 8-1.75v13c-4 0-6.5.5-8 1.75m0-13v13', $isTeacher],
    ['courses.members.index', 'courses.members.*', 'Sinh viên', 'M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm13 9v-1a4 4 0 0 0-3-3.87M16 4.13a3 3 0 0 1 0 5.74', $user->isLecturer()],
    ['quizzes.index', 'quizzes.*', 'Trắc nghiệm', 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-6 9 2 2 4-4', ! $user->isAdmin()],
    ['bookmarks.index', 'bookmarks.*', 'Sổ tay', 'M5 5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16l-7-3.5L5 21V5z', ! $isTeacher],
    ['announcements.index', 'announcements.*', 'Thông báo', 'M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2a2 2 0 0 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0', ! $user->isAdmin()],
    ['analytics.index', 'analytics.*', 'Thống kê', 'M4 20V10m6 10V4m6 16v-7m4 7H2', $isTeacher],
    ['admin.courses.index', 'admin.courses.*', 'Môn học', 'M4 19.5V5a2 2 0 0 1 2-2h12v16H6a2 2 0 0 0-2 2zm0 0A2 2 0 0 0 6 21.5h12M9 7h6', $user->isAdmin()],
    ['admin.users.index', 'admin.users.*', 'Người dùng', 'M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm13 9v-1a4 4 0 0 0-3-3.87M16 4.13a3 3 0 0 1 0 5.74', $user->isAdmin()],
    ['admin.settings.edit', 'admin.settings.*', 'Cấu hình', 'M10.3 4.3a1.7 1.7 0 0 1 3.4 0 1.7 1.7 0 0 0 2.5 1l.1-.1a1.7 1.7 0 0 1 2.4 2.4l-.1.1a1.7 1.7 0 0 0 1 2.5 1.7 1.7 0 0 1 0 3.4 1.7 1.7 0 0 0-1 2.5l.1.1a1.7 1.7 0 0 1-2.4 2.4l-.1-.1a1.7 1.7 0 0 0-2.5 1 1.7 1.7 0 0 1-3.4 0 1.7 1.7 0 0 0-2.5-1l-.1.1a1.7 1.7 0 0 1-2.4-2.4l.1-.1a1.7 1.7 0 0 0-1-2.5 1.7 1.7 0 0 1 0-3.4 1.7 1.7 0 0 0 1-2.5l-.1-.1a1.7 1.7 0 0 1 2.4-2.4l.1.1a1.7 1.7 0 0 0 2.5-1zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z', $user->isAdmin()],
], fn ($l) => $l[4]);
@endphp
@foreach ($links as [$route, $pattern, $label, $icon])
    <x-dynamic-component :component="$component" :href="route($route)" :active="request()->routeIs(...explode('|', $pattern))" class="whitespace-nowrap">
        <svg class="h-4 w-4 me-1.5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
        {{ $label }}
    </x-dynamic-component>
@endforeach
