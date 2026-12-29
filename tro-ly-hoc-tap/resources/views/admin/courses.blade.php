<x-app-layout>
    <x-slot name="title">Môn học</x-slot>
    <x-page-header title="Môn học" subtitle="Tạo môn, phân công giảng viên. Sinh viên vào lớp bằng mã tham gia.">
        <form method="GET" action="{{ route('admin.courses.index') }}" class="flex items-center gap-2">
            <input name="q" value="{{ $search }}" placeholder="Tìm mã hoặc tên môn" aria-label="Tìm môn học" class="input w-52">
            <button class="btn-light">Tìm</button>
            @if ($search !== '')<a href="{{ route('admin.courses.index') }}" class="link text-sm">Bỏ tìm</a>@endif
        </form>
    </x-page-header>
    <x-flash />

    <div class="grid items-start gap-8 lg:grid-cols-[1fr_19rem]">
        <div class="order-2 space-y-5 lg:order-1">
            @forelse ($courses as $course)
                @php($free = $lecturers->whereNotIn('id', $course->lecturers->modelKeys()))
                <section class="panel p-6" x-data="{ edit: false }">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0">
                            <h2 class="flex flex-wrap items-center gap-2.5 text-lg font-semibold"><x-course-tag :course="$course" /> {{ $course->name }}</h2>
                            @if ($course->description)<p class="mt-1 text-sm text-slate-500">{{ $course->description }}</p>@endif
                        </div>
                        <div class="flex items-center gap-4 text-sm">
                            <button type="button" @click="edit = ! edit" class="link" :aria-expanded="edit">Sửa</button>
                            <form method="POST" action="{{ route('admin.courses.destroy', $course) }}" data-confirm="Xóa môn {{ $course->code }}? {{ $course->documents_count }} tài liệu và {{ $course->conversations_count }} hội thoại của môn cũng bị xóa, không khôi phục được." data-confirm-ok="Xóa môn">
                                @csrf @method('DELETE')
                                <button class="link-danger">Xóa</button>
                            </form>
                        </div>
                    </div>

                    <form x-show="edit" x-cloak method="POST" action="{{ route('admin.courses.update', $course) }}" class="mt-4 grid gap-3 rounded-lg bg-slate-50 p-4 sm:grid-cols-[7rem_1fr]">
                        @csrf @method('PUT')
                        <input name="code" value="{{ $course->code }}" required maxlength="20" pattern="[A-Za-z0-9_\-]+" aria-label="Mã môn" class="input uppercase">
                        <input name="name" value="{{ $course->name }}" required minlength="3" maxlength="200" aria-label="Tên môn" class="input">
                        <input name="description" value="{{ $course->description }}" maxlength="1000" placeholder="Mô tả" aria-label="Mô tả" class="input sm:col-span-2">
                        <button class="btn-primary sm:col-span-2 sm:justify-self-start">Lưu thay đổi</button>
                    </form>

                    <dl class="mt-4 flex flex-wrap gap-x-8 gap-y-2 text-sm">
                        <div><dt class="inline text-slate-500">Sinh viên</dt> <dd class="inline"><a href="{{ route('courses.members.index', $course) }}" class="link">{{ $course->students_count }}</a></dd></div>
                        <div><dt class="inline text-slate-500">Tài liệu</dt> <dd class="inline"><a href="{{ route('documents.index', $course) }}" class="link">{{ $course->documents_count }}</a></dd></div>
                        <div><dt class="inline text-slate-500">Hội thoại</dt> <dd class="inline"><a href="{{ route('analytics.show', $course) }}" class="link">{{ $course->conversations_count }}</a></dd></div>
                        <div><dt class="inline text-slate-500">Mã vào lớp</dt> <dd class="inline font-semibold text-slate-800">{{ $course->join_code ?? 'đang đóng' }}</dd></div>
                    </dl>

                    <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4 text-sm">
                        <span class="text-slate-500">Giảng viên</span>
                        @foreach ($course->lecturers as $l)
                            <span class="inline-flex items-center gap-1 rounded-md bg-slate-100 py-1 pe-1 ps-2.5 font-medium text-slate-800">{{ $l->name }}
                                <form method="POST" action="{{ route('admin.courses.members.remove', [$course, $l]) }}" class="flex" data-confirm="Gỡ {{ $l->name }} khỏi môn {{ $course->code }}?" data-confirm-ok="Gỡ">
                                    @csrf @method('DELETE')
                                    <button class="rounded p-1 text-slate-400 hover:text-red-700" aria-label="Gỡ {{ $l->name }}"><x-icon name="close" class="h-3.5 w-3.5" /></button>
                                </form>
                            </span>
                        @endforeach
                        @if ($free->isNotEmpty())
                            <form method="POST" action="{{ route('admin.courses.members.add', $course) }}">
                                @csrf
                                <input type="hidden" name="role_in_course" value="lecturer">
                                <select name="user_id" required class="input w-44 py-1" aria-label="Phân công giảng viên cho {{ $course->code }}" onchange="this.form.submit()">
                                    <option value="" selected disabled>Phân công thêm...</option>
                                    @foreach ($free as $l)<option value="{{ $l->id }}">{{ $l->name }} ({{ $l->email }})</option>@endforeach
                                </select>
                            </form>
                        @elseif ($course->lecturers->isEmpty())
                            <span>Chưa có tài khoản giảng viên. <a href="{{ route('admin.users.index') }}" class="link">Cấp tài khoản</a></span>
                        @endif
                    </div>
                </section>
            @empty
                <div class="panel"><x-empty icon="course" :title="$search !== '' ? 'Không có môn nào khớp' : 'Chưa có môn học'">{{ $search !== '' ? '' : 'Tạo môn đầu tiên bằng biểu mẫu bên cạnh.' }}</x-empty></div>
            @endforelse
            {{ $courses->links() }}
        </div>

        <form method="POST" action="{{ route('admin.courses.store') }}" class="panel order-1 space-y-4 p-6 lg:order-2">
            @csrf
            <h2 class="panel-title">Tạo môn học</h2>
            <div>
                <label class="label" for="code">Mã môn</label>
                <input id="code" name="code" value="{{ old('code') }}" required maxlength="20" pattern="[A-Za-z0-9_\-]+" title="Chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới" placeholder="QTM" class="input w-full uppercase placeholder:normal-case">
            </div>
            <div>
                <label class="label" for="name">Tên môn</label>
                <input id="name" name="name" value="{{ old('name') }}" required minlength="3" maxlength="200" placeholder="Quản trị mạng" class="input w-full">
            </div>
            <div>
                <label class="label" for="description">Mô tả <span class="font-normal text-slate-500">(không bắt buộc)</span></label>
                <textarea id="description" name="description" rows="2" maxlength="1000" class="input w-full">{{ old('description') }}</textarea>
            </div>
            <button class="btn-primary w-full">Tạo môn</button>
            <p class="hint">Mã tham gia lớp được tạo tự động.</p>
        </form>
    </div>
</x-app-layout>
