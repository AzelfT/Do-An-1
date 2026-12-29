{{-- Menu theo vai trò: [nhóm => [route, mẫu route đang mở, nhãn, biểu tượng]] --}}
@php
    $home = ['dashboard', 'dashboard', 'Tổng quan', 'home'];
    $chat = ['chat.index', 'chat.*', 'Hỏi đáp', 'chat'];
    $quiz = ['quizzes.index', 'quizzes.*', 'Trắc nghiệm', 'quiz'];
    $news = ['announcements.index', 'announcements.*', 'Thông báo', 'bell'];
    $docs = ['documents.index', 'documents.*', 'Tài liệu', 'file'];
    $members = ['courses.members.index', 'courses.members.*', 'Sinh viên', 'users'];
    $stats = ['analytics.index', 'analytics.*', 'Thống kê', 'chart'];
    $groups = match (auth()->user()->role) {
        'admin' => [
            '' => [$home],
            'Tổ chức' => [
                ['admin.courses.index', 'admin.courses.*', 'Môn học', 'course'],
                ['admin.users.index', 'admin.users.*', 'Tài khoản', 'users'],
            ],
            'Trong từng môn' => [['courses.members.index', 'courses.members.*', 'Danh sách lớp', 'users'], $docs, $news, $stats],
            'Trợ lý AI' => [$chat, ['admin.settings.edit', 'admin.settings.*', 'Cấu hình', 'settings']],
        ],
        'lecturer' => ['' => [$home], 'Lớp của tôi' => [$docs, $members, $news, $stats], 'Dùng thử trợ lý' => [$chat, $quiz]],
        default => ['' => [$home, $chat], 'Ôn tập' => [['materials.index', 'materials.*', 'Học liệu', 'book'], $quiz, ['bookmarks.index', 'bookmarks.*', 'Sổ tay', 'bookmark']], 'Lớp học' => [$news]],
    };
@endphp
@foreach ($groups as $group => $links)
    <div>
        @if ($group !== '')<div class="mb-1.5 px-3 text-xs text-brand-300">{{ $group }}</div>@endif
        <ul class="space-y-0.5">
            @foreach ($links as [$route, $pattern, $label, $icon])
                <li><a href="{{ route($route) }}" class="side-link" @if (request()->routeIs($pattern)) aria-current="page" @endif><x-icon :name="$icon" /> {{ $label }}</a></li>
            @endforeach
        </ul>
    </div>
@endforeach
