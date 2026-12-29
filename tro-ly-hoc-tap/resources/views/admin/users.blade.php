<x-app-layout>
    <x-slot name="title">Người dùng</x-slot>
    <x-slot name="header">
        <x-page-header title="Quản lý người dùng" subtitle="Tài khoản sinh viên, giảng viên và quản trị viên"
                       icon="M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm13 9v-1a4 4 0 0 0-3-3.87M16 4.13a3 3 0 0 1 0 5.74" />
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        <x-flash />
        @php($roles = ['student' => 'Sinh viên', 'lecturer' => 'Giảng viên', 'admin' => 'Quản trị viên'])
        @php($badge = ['student' => 'bg-brand-50 text-brand-700', 'lecturer' => 'bg-amber-100 text-amber-800', 'admin' => 'bg-rose-100 text-rose-700'])

        <form method="POST" action="{{ route('admin.users.store') }}" class="card grid items-end gap-4 p-5 md:grid-cols-12">
            @csrf
            <div class="md:col-span-3">
                <label class="label" for="name">Họ tên *</label>
                <input id="name" name="name" value="{{ old('name') }}" required minlength="2" maxlength="255" class="input w-full">
            </div>
            <div class="md:col-span-3">
                <label class="label" for="email">Email *</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" class="input w-full">
            </div>
            <div class="md:col-span-2">
                <label class="label" for="password">Mật khẩu *</label>
                <input id="password" name="password" type="password" required minlength="8" maxlength="255" placeholder="Ít nhất 8 ký tự" class="input w-full">
            </div>
            <div class="md:col-span-2">
                <label class="label" for="role">Vai trò *</label>
                <select id="role" name="role" required class="input w-full">
                    <option value="" disabled @selected(! old('role'))>-- Chọn --</option>
                    @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected(old('role') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <button class="btn-primary md:col-span-2">+ Thêm</button>
        </form>

        <div class="card overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-gray-500">
                    <tr><th class="px-5 py-3">Họ tên</th><th class="px-5 py-3">Email</th><th class="px-5 py-3">Vai trò</th><th class="px-5 py-3">Đổi vai trò</th><th class="px-5 py-3"></th></tr>
                </thead>
                <tbody class="divide-y">
                    @foreach ($users as $u)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 font-medium text-gray-800">{{ $u->name }}</td>
                            <td class="px-5 py-3 text-gray-600">{{ $u->email }}</td>
                            <td class="px-5 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $badge[$u->role] }}">{{ $roles[$u->role] }}</span></td>
                            <td class="px-5 py-3">
                                <form method="POST" action="{{ route('admin.users.update', $u) }}">
                                    @csrf @method('PUT')
                                    <select name="role" required onchange="if (confirm('Đổi vai trò của {{ $u->name }}?')) this.form.submit(); else this.value='{{ $u->role }}'" class="input py-1" @disabled($u->id === auth()->id())>
                                        @foreach ($roles as $k => $v)<option value="{{ $k }}" @selected($u->role === $k)>{{ $v }}</option>@endforeach
                                    </select>
                                </form>
                            </td>
                            <td class="px-5 py-3 text-right">
                                @if ($u->id !== auth()->id())
                                    <form method="POST" action="{{ route('admin.users.destroy', $u) }}" onsubmit="return confirm('Xóa người dùng {{ $u->name }}?')">
                                        @csrf @method('DELETE')
                                        <button class="font-medium text-red-600 hover:underline">Xóa</button>
                                    </form>
                                @else
                                    <span class="text-xs text-gray-400">Tài khoản của bạn</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $users->links() }}
    </div>
</x-app-layout>
