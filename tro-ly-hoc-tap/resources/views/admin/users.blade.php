<x-app-layout>
    <x-slot name="title">Người dùng</x-slot>
    <x-slot name="header">
        <x-page-header title="Quản lý người dùng" subtitle="Tài khoản sinh viên (có MSSV), giảng viên và quản trị viên"
                       icon="M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm13 9v-1a4 4 0 0 0-3-3.87M16 4.13a3 3 0 0 1 0 5.74" />
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        <x-flash />
        @php($roles = ['student' => 'Sinh viên', 'lecturer' => 'Giảng viên', 'admin' => 'Quản trị viên'])
        @php($badge = ['student' => 'bg-brand-50 text-brand-700', 'lecturer' => 'bg-amber-100 text-amber-800', 'admin' => 'bg-rose-100 text-rose-700'])

        <form method="POST" action="{{ route('admin.users.store') }}" class="card grid items-end gap-3 p-5 md:grid-cols-12" x-data="{ role: @js(old('role', 'student')) }">
            @csrf
            <div class="md:col-span-2">
                <label class="label" for="role">Vai trò *</label>
                <select id="role" name="role" x-model="role" required class="input w-full">
                    @foreach ($roles as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="md:col-span-2" x-show="role === 'student'">
                <label class="label" for="student_code">MSSV</label>
                <input id="student_code" name="student_code" value="{{ old('student_code') }}" maxlength="30" placeholder="VD: 22004010" class="input w-full uppercase">
            </div>
            <div :class="role === 'student' ? 'md:col-span-2' : 'md:col-span-3'">
                <label class="label" for="name">Họ tên *</label>
                <input id="name" name="name" value="{{ old('name') }}" required minlength="2" maxlength="255" class="input w-full">
            </div>
            <div :class="role === 'student' ? 'md:col-span-3' : 'md:col-span-3'">
                <label class="label" for="email">Email *</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" class="input w-full">
            </div>
            <div :class="role === 'student' ? 'md:col-span-2' : 'md:col-span-2'">
                <label class="label" for="password">Mật khẩu *</label>
                <input id="password" name="password" type="password" required minlength="8" maxlength="255" placeholder="≥ 8 ký tự" class="input w-full">
            </div>
            <button class="btn-primary md:col-span-1">+ Thêm</button>
        </form>

        {{-- Tìm kiếm & lọc --}}
        <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-wrap items-center gap-3">
            <input name="q" value="{{ $search }}" placeholder="Tìm theo tên, email hoặc MSSV..." class="input w-full max-w-sm">
            <select name="role" class="input" onchange="this.form.submit()">
                <option value="">Tất cả vai trò</option>
                @foreach ($roles as $k => $v)
                    <option value="{{ $k }}" @selected($roleFilter === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <button class="btn-light">Lọc</button>
            @if ($search !== '' || $roleFilter !== '')
                <a href="{{ route('admin.users.index') }}" class="text-sm text-gray-500 hover:underline">Xóa lọc</a>
            @endif
        </form>

        <div class="card overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-5 py-3">MSSV</th>
                        <th class="px-5 py-3">Họ tên</th>
                        <th class="px-5 py-3">Email</th>
                        <th class="px-5 py-3">Vai trò</th>
                        <th class="px-5 py-3">Đổi vai trò</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($users as $u)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 font-mono text-xs text-gray-600">
                                @if ($u->role === 'student')
                                    <form method="POST" action="{{ route('admin.users.update', $u) }}" class="flex items-center gap-1">
                                        @csrf @method('PUT')
                                        <input name="student_code" value="{{ $u->student_code }}" maxlength="30" placeholder="Chưa có"
                                               class="input w-28 py-1 text-xs uppercase font-mono">
                                        <button class="text-xs font-medium text-brand-600 hover:underline" title="Lưu MSSV">Lưu</button>
                                    </form>
                                @else
                                    <span class="text-gray-300">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 font-medium text-gray-800">{{ $u->name }}</td>
                            <td class="px-5 py-3 text-gray-600">{{ $u->email }}</td>
                            <td class="px-5 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $badge[$u->role] }}">{{ $roles[$u->role] }}</span></td>
                            <td class="px-5 py-3">
                                <form method="POST" action="{{ route('admin.users.update', $u) }}" data-name="{{ $u->name }}" data-prev="{{ $u->role }}">
                                    @csrf @method('PUT')
                                    <select name="role" required class="input py-1" @disabled($u->id === auth()->id())
                                            onchange="const f = this.form; if (confirm('Đổi vai trò của ' + f.dataset.name + '? Phân công môn cũ sẽ được đặt lại.')) f.submit(); else this.value = f.dataset.prev;">
                                        @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected($u->role === $k)>{{ $v }}</option>@endforeach
                                    </select>
                                </form>
                            </td>
                            <td class="px-5 py-3 text-right">
                                @if ($u->id !== auth()->id())
                                    <form method="POST" action="{{ route('admin.users.destroy', $u) }}" data-name="{{ $u->name }}"
                                          onsubmit="return confirm('Xóa người dùng ' + this.dataset.name + '?')">
                                        @csrf @method('DELETE')
                                        <button class="font-medium text-red-600 hover:underline">Xóa</button>
                                    </form>
                                @else
                                    <span class="text-xs text-gray-400">Tài khoản của bạn</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-8 text-center text-gray-400">Không tìm thấy người dùng phù hợp.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $users->links() }}
    </div>
</x-app-layout>
