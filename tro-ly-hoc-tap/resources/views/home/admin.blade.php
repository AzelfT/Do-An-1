<x-app-layout>
    <x-slot name="title">Tổng quan</x-slot>
    <x-page-header title="Tổng quan hệ thống">
        <a href="{{ route('admin.users.index') }}" class="btn-light">Cấp tài khoản</a>
        <a href="{{ route('admin.courses.index') }}" class="btn-primary">Tạo môn học</a>
    </x-page-header>
    <x-flash />

    <dl class="panel grid grid-cols-2 divide-slate-200 lg:grid-cols-4 lg:divide-x">
        @foreach ([['Sinh viên', $counts['students']], ['Giảng viên', $counts['lecturers']], ['Môn học', $counts['courses']], ['Tài liệu dùng được', $counts['documents']]] as [$label, $n])
            <div class="px-6 py-5"><dt class="text-sm text-slate-500">{{ $label }}</dt><dd class="mt-0.5 text-3xl font-bold tabular-nums text-brand-900">{{ $n }}</dd></div>
        @endforeach
    </dl>

    @php
        $todo = collect();
        if ($studentsWithoutCourse) $todo->push([route('admin.users.index', ['role' => 'student', 'chua_co_lop' => 1]), "{$studentsWithoutCourse} sinh viên chưa có lớp nào", 'Xem danh sách']);
        foreach ($coursesWithoutLecturer as $c) $todo->push([route('admin.courses.index', ['q' => $c->code]), "Môn {$c->code} chưa có giảng viên", 'Phân công']);
        foreach ($coursesWithoutDocuments as $c) $todo->push([route('documents.index', $c), "Môn {$c->code} chưa có tài liệu nào dùng được", 'Mở tài liệu']);
        foreach ($failedDocuments as $d) $todo->push([route('documents.index', $d->course), "{$d->original_name} (môn {$d->course->code}) xử lý lỗi", 'Kiểm tra']);
    @endphp
    <div class="mt-10 grid gap-8 lg:grid-cols-[1fr_1.9fr]">
        <section>
            <h2 class="mb-3 text-lg font-semibold">Cần xử lý</h2>
            <ul class="panel divide-y divide-slate-100">
                @forelse ($todo as [$url, $text, $action])
                    <li class="flex items-center justify-between gap-4 px-4 py-3 text-sm"><span class="min-w-0 break-words text-slate-800">{{ $text }}</span><a href="{{ $url }}" class="link shrink-0">{{ $action }}</a></li>
                @empty
                    <li><x-empty icon="check" title="Không có việc tồn đọng">Mọi sinh viên đã có lớp, mọi môn đã có giảng viên và tài liệu.</x-empty></li>
                @endforelse
            </ul>
        </section>
        <section>
            <div class="mb-3 flex items-baseline justify-between"><h2 class="text-lg font-semibold">Môn học</h2><a href="{{ route('admin.courses.index') }}" class="link text-sm">Quản lý môn học</a></div>
            <div class="panel overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th>Môn</th><th>Giảng viên</th><th class="num">Sinh viên</th><th class="num">Tài liệu</th><th class="num">Hội thoại</th></tr></thead>
                    <tbody>
                        @forelse ($courses as $c)
                            <tr>
                                <td><div class="flex items-center gap-2.5"><x-course-tag :course="$c" /><a href="{{ route('courses.members.index', $c) }}" class="font-medium text-slate-800 hover:text-brand-700">{{ $c->name }}</a></div></td>
                                <td class="text-slate-600">{{ $c->lecturers->pluck('name')->join(', ') ?: 'Chưa phân công' }}</td>
                                <td class="num">{{ $c->students_count }}</td><td class="num">{{ $c->documents_count }}</td><td class="num">{{ $c->conversations_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty icon="course" title="Chưa có môn học">Tạo môn đầu tiên rồi phân công giảng viên.</x-empty></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
