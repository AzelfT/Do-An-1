{{-- Mật khẩu tạm vừa cấp: chỉ hiện một lần, không lưu lại ở đâu --}}
@if ($list = session('credentials'))
    @php $copy = collect($list)->map(fn ($c) => implode("\t", [$c['code'], $c['name'], $c['email'], $c['password']]))->implode("\n"); @endphp
    <section class="panel mb-6 border-amber-300 bg-amber-50">
        <div class="flex flex-wrap items-start justify-between gap-3 p-5 pb-3">
            <div>
                <h2 class="panel-title">Mật khẩu tạm, chỉ hiện một lần</h2>
                <p class="mt-1 text-sm text-slate-600">Chép lại và gửi cho từng người. Lần đăng nhập đầu, hệ thống yêu cầu họ đổi mật khẩu.</p>
            </div>
            <button type="button" class="btn-light btn-sm" data-copy="{{ $copy }}">Chép tất cả</button>
        </div>
        <div class="max-h-72 overflow-auto px-2 pb-3">
            <table class="tbl">
                <thead><tr><th>MSSV</th><th>Họ tên</th><th>Email</th><th>Mật khẩu tạm</th></tr></thead>
                <tbody>
                    @foreach ($list as $c)
                        <tr><td>{{ $c['code'] ?? '' }}</td><td>{{ $c['name'] }}</td><td>{{ $c['email'] }}</td><td class="select-all font-mono font-semibold">{{ $c['password'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
