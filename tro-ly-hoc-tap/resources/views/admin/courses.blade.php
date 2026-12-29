<x-app-layout>
    <x-slot name="title">Môn học</x-slot>
    <x-slot name="header">
        <x-page-header title="Quản lý môn học" subtitle="Tạo môn học và phân công giảng viên, sinh viên"
                       icon="M4 19.5V5a2 2 0 0 1 2-2h12v16H6a2 2 0 0 0-2 2zm0 0A2 2 0 0 0 6 21.5h12M9 7h6" />
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        <x-flash />

        <form method="POST" action="{{ route('admin.courses.store') }}" class="card grid items-end gap-4 p-5 md:grid-cols-12">
            @csrf
            <div class="md:col-span-2">
                <label class="label" for="code">Mã môn *</label>
                <input id="code" name="code" value="{{ old('code') }}" required maxlength="20" pattern="[A-Za-z0-9_\-]+"
                       title="Chỉ gồm chữ không dấu, số, dấu gạch ngang hoặc gạch dưới" placeholder="VD: QTM" class="input w-full uppercase">
            </div>
            <div class="md:col-span-4">
                <label class="label" for="name">Tên môn *</label>
                <input id="name" name="name" value="{{ old('name') }}" required minlength="3" maxlength="200" placeholder="VD: Quản trị mạng" class="input w-full">
            </div>
            <div class="md:col-span-4">
                <label class="label" for="description">Mô tả</label>
                <input id="description" name="description" value="{{ old('description') }}" maxlength="1000" class="input w-full">
            </div>
            <button class="btn-primary md:col-span-2">+ Thêm môn</button>
        </form>

        <form method="GET" action="{{ route('admin.courses.index') }}" class="flex items-center gap-3">
            <input name="q" value="{{ $search }}" placeholder="Tìm mã môn hoặc tên môn..." class="input w-full max-w-sm">
            <button class="btn-light">Tìm</button>
            @if ($search !== '')
                <a href="{{ route('admin.courses.index') }}" class="text-sm text-gray-500 hover:underline">Xóa lọc</a>
            @endif
        </form>

        @forelse ($courses as $course)
            @php
                $memberIds = $course->users->pluck('id')->all();
                $freeLecturers = $lecturers->whereNotIn('id', $memberIds)->map(fn ($u) => ['id' => $u->id, 'label' => "{$u->name} – {$u->email}"])->values();
                $freeStudents = $students->whereNotIn('id', $memberIds)->map(fn ($u) => ['id' => $u->id, 'label' => ($u->student_code ? "[{$u->student_code}] " : '')."{$u->name} – {$u->email}"])->values();
                $lecturerCount = $course->users->where('pivot.role_in_course', 'lecturer')->count();
            @endphp
            <div class="card p-5" x-data="{ edit: false, role: '', lecturers: @js($freeLecturers), students: @js($freeStudents), get list() { return this.role === 'lecturer' ? this.lecturers : (this.role === 'student' ? this.students : []); } }">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-lg bg-brand-600 text-xs font-bold text-white">{{ \Illuminate\Support\Str::limit($course->code, 5, '') }}</span>
                        <div>
                            <div class="font-semibold text-gray-800">{{ $course->code }} – {{ $course->name }}</div>
                            <div class="text-xs text-gray-500">{{ $course->documents_count }} tài liệu · {{ $lecturerCount }} giảng viên · {{ $course->users->count() - $lecturerCount }} sinh viên · {{ $course->conversations_count }} hội thoại</div>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-4 text-sm">
                        <a href="{{ route('courses.members.index', $course) }}" class="font-medium text-brand-600 hover:underline">Quản lý SV</a>
                        <a href="{{ route('documents.index', $course) }}" class="font-medium text-brand-600 hover:underline">Tài liệu</a>
                        <a href="{{ route('analytics.show', $course) }}" class="font-medium text-brand-600 hover:underline">Thống kê</a>
                        <button type="button" @click="edit = !edit" class="font-medium text-gray-600 hover:underline">Sửa</button>
                        <form method="POST" action="{{ route('admin.courses.destroy', $course) }}" data-code="{{ $course->code }}"
                              onsubmit="return confirm('Xóa môn ' + this.dataset.code + ' cùng toàn bộ tài liệu và hội thoại?')">
                            @csrf @method('DELETE')
                            <button class="font-medium text-red-600 hover:underline">Xóa</button>
                        </form>
                    </div>
                </div>

                <form x-show="edit" x-cloak method="POST" action="{{ route('admin.courses.update', $course) }}" class="mt-4 grid gap-2 rounded-xl bg-slate-50 p-3 md:grid-cols-12">
                    @csrf @method('PUT')
                    <input name="code" value="{{ $course->code }}" required maxlength="20" pattern="[A-Za-z0-9_\-]+" class="input uppercase md:col-span-2">
                    <input name="name" value="{{ $course->name }}" required minlength="3" maxlength="200" class="input md:col-span-4">
                    <input name="description" value="{{ $course->description }}" maxlength="1000" placeholder="Mô tả" class="input md:col-span-4">
                    <button class="btn-primary md:col-span-2">Lưu</button>
                </form>

                <div class="mt-4 flex flex-wrap gap-2">
                    @forelse ($course->users->sortBy('pivot.role_in_course') as $member)
                        @php $isLecturer = $member->pivot->role_in_course === 'lecturer'; @endphp
                        <div class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-medium {{ $isLecturer ? 'bg-amber-100 text-amber-800' : 'bg-brand-50 text-brand-700' }}">
                            <span>{{ $member->student_code ? "[{$member->student_code}] " : '' }}{{ $member->name }} · {{ $isLecturer ? 'GV' : 'SV' }}</span>
                            <form method="POST" action="{{ route('admin.courses.members.remove', [$course, $member]) }}" data-name="{{ $member->name }}"
                                  onsubmit="return confirm('Gỡ ' + this.dataset.name + ' khỏi môn?')">
                                @csrf @method('DELETE')
                                <button class="ms-1 text-gray-400 hover:text-red-600" title="Gỡ khỏi môn">×</button>
                            </form>
                        </div>
                    @empty
                        <span class="text-sm text-gray-400">Chưa có giảng viên hoặc sinh viên nào.</span>
                    @endforelse
                </div>

                {{-- Gán người dùng: dùng x-for thay vì x-show trên <option> để tương thích mọi trình duyệt (Safari, Chrome, Edge) --}}
                <form method="POST" action="{{ route('admin.courses.members.add', $course) }}" class="mt-4 flex flex-wrap items-center gap-2 border-t pt-4">
                    @csrf
                    <select name="role_in_course" x-model="role" required class="input">
                        <option value="" disabled>-- Vai trò trong môn --</option>
                        <option value="lecturer">Giảng viên</option>
                        <option value="student">Sinh viên</option>
                    </select>
                    <select name="user_id" required class="input min-w-[18rem]" :disabled="role === ''">
                        <option value="" disabled selected x-text="role === '' ? '-- Chọn vai trò trước --' : (list.length ? '-- Chọn người dùng --' : '-- Đã hết người khả dụng --')"></option>
                        <template x-for="u in list" :key="u.id">
                            <option :value="u.id" x-text="u.label"></option>
                        </template>
                    </select>
                    <button class="btn-light" :disabled="role === '' || list.length === 0">Gán vào môn</button>
                </form>
            </div>
        @empty
            <div class="card p-8 text-center text-gray-500">Chưa có môn học nào.</div>
        @endforelse
        {{ $courses->links() }}
    </div>
</x-app-layout>
