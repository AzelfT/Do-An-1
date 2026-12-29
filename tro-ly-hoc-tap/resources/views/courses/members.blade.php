<x-app-layout>
    <x-slot name="title">Sinh viên</x-slot>
    <x-page-header :title="$course ? 'Sinh viên lớp '.$course->code : 'Sinh viên'" :subtitle="$course?->name">
        <x-course-switcher :courses="$courses" :current="$course" route="courses.members.index" />
        @if ($course)<a href="{{ route('analytics.export', [$course, 'type' => 'students']) }}" class="btn-light"><x-icon name="download" class="h-4 w-4" /> Tải danh sách CSV</a>@endif
    </x-page-header>
    <x-flash />

    @if (! $course)
        <div class="panel"><x-empty icon="users" title="Chưa có lớp nào">{{ auth()->user()->isAdmin() ? 'Tạo môn học trước rồi quay lại đây.' : 'Quản trị viên sẽ phân công môn cho bạn.' }}</x-empty></div>
    @else
        <div class="grid items-start gap-8 lg:grid-cols-[1fr_18rem]">
            <section class="order-2 min-w-0 lg:order-1">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <form method="GET" action="{{ route('courses.members.index', $course) }}" class="flex items-center gap-2">
                        <input name="q" value="{{ $search }}" placeholder="Tìm MSSV, họ tên, email" aria-label="Tìm sinh viên" class="input w-60">
                        <button class="btn-light">Tìm</button>
                        @if ($search !== '')<a href="{{ route('courses.members.index', $course) }}" class="link text-sm">Bỏ tìm</a>@endif
                    </form>
                    <span class="text-sm text-slate-500">{{ $search !== '' ? $students->count().' trên '.$totalStudents : $totalStudents }} sinh viên</span>
                </div>
                <div class="panel overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>Sinh viên</th><th>MSSV</th><th class="num">Câu hỏi</th><th class="num">Trắc nghiệm</th><th class="num">Điểm TB</th><th><span class="sr-only">Thao tác</span></th></tr></thead>
                        <tbody>
                            @forelse ($students as $s)
                                @php($act = $activity[$s->id])
                                <tr>
                                    <td><div class="font-medium text-slate-800">{{ $s->name }}</div><div class="text-[13px] text-slate-500">{{ $s->email }}</div></td>
                                    <td class="tabular-nums text-slate-600">{{ $s->student_code ?? 'Chưa khai' }}</td>
                                    <td class="num">{{ $act['questions'] }}</td>
                                    <td class="num">{{ $act['quizzes'] }}</td>
                                    <td class="num">{{ $act['avg_pct'] !== null ? number_format($act['avg_pct'], 0).'%' : '–' }}</td>
                                    <td class="num">
                                        <form method="POST" action="{{ route('courses.students.remove', [$course, $s]) }}" data-confirm="Gỡ {{ $s->name }} khỏi lớp {{ $course->code }}? Tài khoản vẫn còn, chỉ không hỏi được tài liệu lớp này nữa." data-confirm-ok="Gỡ khỏi lớp">
                                            @csrf @method('DELETE')
                                            <button class="btn-icon -my-1 hover:!bg-red-50 hover:!text-red-700" title="Gỡ khỏi lớp" aria-label="Gỡ {{ $s->name }} khỏi lớp"><x-icon name="trash" /></button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6"><x-empty icon="users" :title="$search !== '' ? 'Không có sinh viên nào khớp' : 'Lớp chưa có sinh viên'">{{ $search !== '' ? '' : 'Gửi mã tham gia cho lớp, hoặc dán danh sách MSSV vào ô bên cạnh.' }}</x-empty></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="order-1 space-y-6 lg:order-2">
                <section class="panel p-6">
                    <h2 class="panel-title">Mã tham gia lớp</h2>
                    @if ($course->join_code)
                        <p class="mt-3 select-all rounded-lg bg-brand-50 py-3 text-center text-2xl font-bold tracking-[.12em] text-brand-800">{{ $course->join_code }}</p>
                        <p class="hint">Sinh viên nhập mã này khi đăng ký, hoặc ở trang Tổng quan nếu đã có tài khoản.</p>
                        <div class="mt-4 grid grid-cols-2 gap-2">
                            <button type="button" class="btn-light btn-sm" data-copy="{{ $course->join_code }}">Chép mã</button>
                            <button type="button" class="btn-light btn-sm" data-copy="{{ route('register', ['ma' => $course->join_code]) }}">Chép link</button>
                        </div>
                        <div class="mt-4 flex justify-between text-sm">
                            <form method="POST" action="{{ route('courses.join-code.renew', $course) }}" data-confirm="Đổi mã mới? Mã {{ $course->join_code }} sẽ hết tác dụng ngay, sinh viên đang học không bị ảnh hưởng." data-confirm-ok="Đổi mã">@csrf<button class="link">Đổi mã</button></form>
                            <form method="POST" action="{{ route('courses.join-code.close', $course) }}" data-confirm="Đóng lớp {{ $course->code }}? Không ai tự vào lớp được nữa cho tới khi bạn mở lại." data-confirm-ok="Đóng lớp">@csrf @method('DELETE')<button class="link-danger">Đóng lớp</button></form>
                        </div>
                    @else
                        <p class="mt-2 text-sm text-slate-600">Lớp đang đóng, sinh viên không tự vào được.</p>
                        <form method="POST" action="{{ route('courses.join-code.renew', $course) }}" class="mt-4">@csrf<button class="btn-primary w-full">Mở lớp và tạo mã</button></form>
                    @endif
                </section>

                <form method="POST" action="{{ route('courses.students.add', $course) }}" class="panel p-6" data-busy="Đang thêm...">
                    @csrf
                    <h2 class="panel-title">Thêm sinh viên đã có tài khoản</h2>
                    <label class="sr-only" for="identifiers">MSSV hoặc email</label>
                    <textarea id="identifiers" name="identifiers" rows="5" required maxlength="20000" placeholder="22004005&#10;22004006&#10;sv@vlute.edu.vn" class="input mt-3 w-full">{{ old('identifiers') }}</textarea>
                    <p class="hint">Mỗi dòng một MSSV hoặc email. Có thể dán cả bảng từ Excel.</p>
                    <button class="btn-primary mt-4 w-full">Thêm vào lớp</button>
                    <p class="hint">Bạn nào chưa có tài khoản thì {{ auth()->user()->isAdmin() ? '' : 'tự đăng ký bằng mã lớp, hoặc quản trị viên cấp.' }}@if (auth()->user()->isAdmin())<a href="{{ route('admin.users.index') }}" class="link">cấp ở trang Tài khoản</a>.@endif</p>
                </form>
            </div>
        </div>
    @endif
</x-app-layout>
