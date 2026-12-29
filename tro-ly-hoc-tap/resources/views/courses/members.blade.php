<x-app-layout>
    <x-slot name="title">Sinh viên môn học</x-slot>
    <x-slot name="header">
        <x-page-header title="Quản lý sinh viên" :subtitle="$course ? 'Thêm, tạo tài khoản hoặc import CSV sinh viên cho môn '.$course->code : 'Chọn môn học bạn đang giảng dạy'"
                       icon="M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm13 9v-1a4 4 0 0 0-3-3.87M16 4.13a3 3 0 0 1 0 5.74">
            @if ($courses->isNotEmpty())
                <select onchange="location.href=this.value" class="rounded-lg border-0 bg-white/95 text-sm text-gray-800 focus:ring-2 focus:ring-white">
                    @foreach ($courses as $c)
                        <option value="{{ route('courses.members.index', $c) }}" @selected($course && $course->id === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
                    @endforeach
                </select>
                @if ($course)
                    <a href="{{ route('analytics.export', [$course, 'type' => 'students']) }}" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-medium ring-1 ring-white/30 hover:bg-white/25">Xuất CSV</a>
                @endif
            @endif
        </x-page-header>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        <x-flash />
        @if (! $course)
            <div class="card p-8 text-center text-gray-500">Bạn chưa được phân công giảng dạy môn nào.</div>
        @else
            {{-- 3 cách thêm sinh viên: có sẵn, tạo nhanh, import CSV --}}
            <div class="grid gap-5 lg:grid-cols-3">
                <form method="POST" action="{{ route('courses.students.add', $course) }}" class="card p-5 space-y-3">
                    @csrf
                    <div class="font-semibold text-gray-800">1. Thêm sinh viên có sẵn</div>
                    <div>
                        <label class="label">Chọn trong danh sách</label>
                        <select name="user_id" class="input w-full">
                            <option value="">-- Chọn sinh viên --</option>
                            @foreach ($availableStudents as $s)
                                <option value="{{ $s->id }}">{{ $s->student_code ? "[{$s->student_code}] " : '' }}{{ $s->name }} – {{ $s->email }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label">Hoặc nhập MSSV / Email</label>
                        <input name="identifier" placeholder="VD: 22004005 hoặc sv@tlht.test" class="input w-full">
                    </div>
                    <button class="btn-primary w-full">Thêm vào môn</button>
                </form>

                <form method="POST" action="{{ route('courses.students.create', $course) }}" class="card p-5 space-y-3">
                    @csrf
                    <div class="font-semibold text-gray-800">2. Tạo tài khoản SV & thêm ngay</div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="label">MSSV *</label>
                            <input name="student_code" required maxlength="30" placeholder="22004010" class="input w-full uppercase font-mono">
                        </div>
                        <div>
                            <label class="label">Mật khẩu (tùy chọn)</label>
                            <input name="password" type="password" minlength="8" placeholder="Tự sinh" class="input w-full">
                        </div>
                    </div>
                    <input name="name" required minlength="2" maxlength="255" placeholder="Họ và tên sinh viên *" class="input w-full">
                    <input name="email" type="email" required maxlength="255" placeholder="Email sinh viên *" class="input w-full">
                    <button class="btn-primary w-full">Tạo & thêm vào môn</button>
                </form>

                <form method="POST" action="{{ route('courses.students.import', $course) }}" enctype="multipart/form-data" class="card p-5 flex flex-col justify-between space-y-3">
                    @csrf
                    <div class="space-y-2">
                        <div class="font-semibold text-gray-800">3. Import danh sách CSV</div>
                        <p class="text-xs text-gray-500">Mỗi dòng gồm 3 cột: <code class="rounded bg-slate-100 px-1">mssv,ho_ten,email</code>. Tài khoản chưa có sẽ tự được tạo với mật khẩu mặc định <code class="rounded bg-slate-100 px-1">&lt;MSSV&gt;@Tlht</code>.</p>
                        <input type="file" name="csv" accept=".csv,.txt" required class="input w-full py-2 text-xs">
                    </div>
                    <button class="btn-light w-full">Tải lên & Import CSV</button>
                </form>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <form method="GET" action="{{ route('courses.members.index', $course) }}" class="flex items-center gap-2">
                    <input name="q" value="{{ $search }}" placeholder="Tìm theo MSSV, họ tên hoặc email..." class="input w-72">
                    <button class="btn-light">Tìm</button>
                    @if ($search !== '')
                        <a href="{{ route('courses.members.index', $course) }}" class="text-sm text-gray-500 hover:underline">Xóa lọc</a>
                    @endif
                </form>
                <div class="text-sm text-gray-500">Tổng cộng: <b class="text-gray-800">{{ $students->count() }}</b> sinh viên</div>
            </div>

            <div class="card overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-3">MSSV</th>
                            <th class="px-4 py-3">Họ tên</th>
                            <th class="px-4 py-3">Email</th>
                            <th class="px-4 py-3 text-right">Câu đã hỏi</th>
                            <th class="px-4 py-3 text-right">Bài trắc nghiệm</th>
                            <th class="px-4 py-3 text-right">Điểm TB</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse ($students as $s)
                            @php $act = $activity[$s->id] ?? ['questions' => 0, 'quizzes' => 0, 'avg_pct' => null]; @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-mono text-xs font-semibold text-brand-700">{{ $s->student_code ?? '—' }}</td>
                                <td class="px-4 py-3 font-medium text-gray-800">{{ $s->name }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $s->email }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ $act['questions'] }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ $act['quizzes'] }}</td>
                                <td class="px-4 py-3 text-right tabular-nums font-medium {{ $act['avg_pct'] !== null ? 'text-accent-700' : 'text-gray-400' }}">
                                    {{ $act['avg_pct'] !== null ? $act['avg_pct'].'%' : '—' }}
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <form method="POST" action="{{ route('courses.students.remove', [$course, $s]) }}" data-name="{{ $s->name }}"
                                          onsubmit="return confirm('Gỡ sinh viên ' + this.dataset.name + ' khỏi môn?')">
                                        @csrf @method('DELETE')
                                        <button class="font-medium text-red-600 hover:underline">Gỡ</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-5 py-10 text-center text-gray-400">Môn học chưa có sinh viên nào.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-app-layout>
