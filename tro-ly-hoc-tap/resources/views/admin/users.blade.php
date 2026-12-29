<x-app-layout>
    <x-slot name="title">Tài khoản</x-slot>
    @php($roles = ['student' => 'Sinh viên', 'lecturer' => 'Giảng viên', 'admin' => 'Quản trị viên'])
    @php($badge = ['student' => 'bg-brand-50 text-brand-700', 'lecturer' => 'bg-accent-100 text-accent-700', 'admin' => 'bg-slate-800 text-white'])
    <x-page-header title="Tài khoản" subtitle="Chỉ quản trị viên cấp tài khoản. Sinh viên cũng tự đăng ký được nếu có mã tham gia lớp." />
    <x-flash />
    <x-credentials />

    <div class="mb-10 grid items-start gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('admin.users.store') }}" class="panel space-y-4 p-6" x-data="{ role: @js(old('role', 'student')) }" data-busy="Đang tạo...">
            @csrf
            <h2 class="panel-title">Cấp một tài khoản</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="role">Vai trò</label>
                    <select id="role" name="role" x-model="role" required class="input w-full">@foreach ($roles as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                </div>
                <div x-show="role !== 'admin'">
                    <label class="label" for="course_id" x-text="role === 'student' ? 'Lớp' : 'Phân công dạy (không bắt buộc)'">Lớp</label>
                    <select id="course_id" name="course_id" class="input w-full" :required="role === 'student'" :disabled="role === 'admin'">
                        <option value="">Chọn môn</option>
                        @foreach ($courses as $c)<option value="{{ $c->id }}" @selected((int) old('course_id') === $c->id)>{{ $c->code }} – {{ $c->name }}</option>@endforeach
                    </select>
                </div>
                <div x-show="role === 'student'">
                    <label class="label" for="student_code">MSSV</label>
                    <input id="student_code" name="student_code" value="{{ old('student_code') }}" maxlength="30" placeholder="22004010" class="input w-full uppercase" :required="role === 'student'" :disabled="role !== 'student'">
                </div>
                <div>
                    <label class="label" for="name">Họ tên</label>
                    <input id="name" name="name" value="{{ old('name') }}" required minlength="2" maxlength="255" class="input w-full">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="email">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" class="input w-full">
                </div>
            </div>
            <button class="btn-primary">Tạo tài khoản</button>
            <p class="hint">Hệ thống tự sinh mật khẩu tạm và hiện ra một lần để bạn gửi cho người dùng.</p>
        </form>

        <form method="POST" action="{{ route('admin.users.import') }}" enctype="multipart/form-data" class="panel space-y-4 p-6" data-busy="Đang nhập danh sách...">
            @csrf
            <h2 class="panel-title">Cấp cho cả lớp từ file CSV</h2>
            <div>
                <label class="label" for="import_course">Lớp</label>
                <select id="import_course" name="course_id" required class="input w-full">
                    <option value="">Chọn môn</option>
                    @foreach ($courses as $c)<option value="{{ $c->id }}">{{ $c->code }} – {{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="label" for="csv">File CSV</label>
                <input id="csv" type="file" name="csv" accept=".csv,.txt" required class="block w-full rounded-lg border border-slate-300 bg-white text-sm text-slate-600 file:me-3 file:border-0 file:border-r file:border-slate-300 file:bg-slate-50 file:px-4 file:py-2 file:font-medium file:text-slate-700">
                <pre class="mt-3 overflow-x-auto rounded-lg bg-slate-50 px-4 py-3 text-[13px] leading-6 text-slate-700">mssv,ho_ten,email
22004010,Nguyễn Văn A,a@student.vlute.edu.vn</pre>
            </div>
            <button class="btn-primary">Nhập danh sách</button>
            <p class="hint">Ai đã có tài khoản thì chỉ được thêm vào lớp, mật khẩu giữ nguyên. Tối đa 300 dòng mỗi lần.</p>
        </form>
    </div>

    <form method="GET" action="{{ route('admin.users.index') }}" class="mb-3 flex flex-wrap items-center gap-2">
        <input name="q" value="{{ $search }}" placeholder="Tìm tên, email, MSSV" aria-label="Tìm tài khoản" class="input w-60">
        <select name="role" class="input" onchange="this.form.submit()" aria-label="Lọc theo vai trò">
            <option value="">Mọi vai trò</option>
            @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected($roleFilter === $k)>{{ $v }}</option>@endforeach
        </select>
        <label class="flex items-center gap-2 px-1 text-sm text-slate-600"><input type="checkbox" name="chua_co_lop" value="1" @checked($noCourse) onchange="this.form.submit()" class="rounded border-slate-300 text-brand-600"> Chưa có lớp</label>
        <button class="btn-light">Tìm</button>
        @if ($search !== '' || $roleFilter !== '' || $noCourse)<a href="{{ route('admin.users.index') }}" class="link text-sm">Bỏ lọc</a>@endif
        <span class="ms-auto text-sm text-slate-500">{{ $users->total() }} tài khoản</span>
    </form>

    <div class="panel overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>Họ tên</th><th>MSSV</th><th>Vai trò</th><th>Lớp</th><th><span class="sr-only">Thao tác</span></th></tr></thead>
            @forelse ($users as $u)
                <tbody x-data="{ edit: false, role: @js($u->role) }" class="border-b border-slate-100 last:border-b-0">
                    <tr>
                        <td><div class="font-medium text-slate-800">{{ $u->name }}</div><div class="text-[13px] text-slate-500">{{ $u->email }}</div></td>
                        <td class="tabular-nums text-slate-600">{{ $u->role === 'student' ? ($u->student_code ?? 'Chưa có') : '' }}</td>
                        <td><span class="badge {{ $badge[$u->role] }}">{{ $roles[$u->role] }}</span></td>
                        <td>
                            <div class="flex flex-wrap gap-1">
                                @forelse ($u->courses as $c)<x-course-tag :course="$c" />@empty<span class="text-[13px] {{ $u->role === 'admin' ? 'text-slate-400' : 'font-medium text-amber-700' }}">{{ $u->role === 'admin' ? 'Mọi môn' : 'Chưa có lớp' }}</span>@endforelse
                            </div>
                        </td>
                        <td>
                            <div class="flex items-center justify-end gap-4 whitespace-nowrap">
                                @if ($u->id === auth()->id())
                                    <a href="{{ route('profile.edit') }}" class="link">Hồ sơ của bạn</a>
                                @else
                                    <button type="button" class="link" @click="edit = ! edit" :aria-expanded="edit">Sửa</button>
                                    <form method="POST" action="{{ route('admin.users.reset-password', $u) }}" data-confirm="Cấp mật khẩu tạm mới cho {{ $u->name }}? Mật khẩu hiện tại sẽ không dùng được nữa." data-confirm-ok="Cấp lại">@csrf<button class="link">Cấp lại mật khẩu</button></form>
                                    <form method="POST" action="{{ route('admin.users.destroy', $u) }}" data-confirm="Xóa tài khoản {{ $u->name }}? Hội thoại, sổ tay và bài trắc nghiệm của người này cũng bị xóa." data-confirm-ok="Xóa tài khoản">@csrf @method('DELETE')<button class="link-danger">Xóa</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @if ($u->id !== auth()->id())
                        <tr x-show="edit" x-cloak>
                            <td colspan="5" class="!bg-slate-50">
                                <form method="POST" action="{{ route('admin.users.update', $u) }}" class="flex flex-wrap items-end gap-3">
                                    @csrf @method('PUT')
                                    <label class="text-[13px] text-slate-600">Họ tên<input name="name" value="{{ $u->name }}" required minlength="2" maxlength="255" class="input mt-1 block w-48"></label>
                                    <label class="text-[13px] text-slate-600">Email<input name="email" type="email" value="{{ $u->email }}" required maxlength="255" class="input mt-1 block w-56"></label>
                                    <label class="text-[13px] text-slate-600">Vai trò<select name="role" x-model="role" class="input mt-1 block">@foreach ($roles as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
                                    <label class="text-[13px] text-slate-600" x-show="role === 'student'">MSSV<input name="student_code" value="{{ $u->student_code }}" maxlength="30" class="input mt-1 block w-32 uppercase" :required="role === 'student'" :disabled="role !== 'student'"></label>
                                    <button class="btn-primary">Lưu</button>
                                    <p x-show="role !== @js($u->role)" class="w-full text-[13px] text-amber-800">Đổi vai trò sẽ bỏ các lớp hiện tại của người này, bạn cần gán lại sau.</p>
                                </form>
                            </td>
                        </tr>
                    @endif
                </tbody>
            @empty
                <tbody><tr><td colspan="5"><x-empty icon="users" title="Không có tài khoản nào khớp" /></td></tr></tbody>
            @endforelse
        </table>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>
</x-app-layout>
