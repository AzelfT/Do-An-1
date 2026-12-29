<x-app-layout>
    <x-slot name="title">Tài liệu</x-slot>
    <x-slot name="header">
        <x-page-header title="Tài liệu môn học" subtitle="Tải giáo trình, bài giảng để trợ lý trả lời sinh viên"
                       icon="M12 6.25C10.5 5 8 4.5 4 4.5v13c4 0 6.5.5 8 1.75m0-13c1.5-1.25 4-1.75 8-1.75v13c-4 0-6.5.5-8 1.75m0-13v13">
            @if ($courses->isNotEmpty())
                <select onchange="location.href=this.value" class="rounded-lg border-0 bg-white/95 text-sm text-gray-800 focus:ring-2 focus:ring-white">
                    @foreach ($courses as $c)
                        <option value="{{ route('documents.index', $c) }}" @selected($course && $course->id === $c->id)>{{ $c->code }} – {{ $c->name }}</option>
                    @endforeach
                </select>
                @if ($course)
                    <a href="{{ route('courses.members.index', $course) }}" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-medium ring-1 ring-white/30 hover:bg-white/25">Sinh viên</a>
                    <a href="{{ route('analytics.show', $course) }}" class="rounded-lg bg-white/15 px-3 py-2 text-sm font-medium ring-1 ring-white/30 hover:bg-white/25">Thống kê</a>
                @endif
            @endif
        </x-page-header>
    </x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <x-flash />
        @if (! $course)
            <div class="card p-8 text-center text-gray-500">Bạn chưa được gán dạy môn nào. Liên hệ quản trị viên.</div>
        @else
            <div class="mb-6 grid gap-4 sm:grid-cols-3">
                <div class="card p-5">
                    <div class="text-sm text-gray-500">Tổng số tài liệu</div>
                    <div id="stat-total" class="mt-1 text-3xl font-bold text-brand-700">{{ $totals['count'] }}</div>
                </div>
                <div class="card p-5">
                    <div class="text-sm text-gray-500">Sẵn sàng & đang hiển thị</div>
                    <div id="stat-ready" class="mt-1 text-3xl font-bold text-accent-600">{{ $totals['ready'] }}</div>
                </div>
                <div class="card p-5">
                    <div class="text-sm text-gray-500">Số đoạn đang lập chỉ mục</div>
                    <div id="stat-chunks" class="mt-1 text-3xl font-bold text-sky-600">{{ $totals['chunks'] }}</div>
                </div>
            </div>

            <form method="POST" action="{{ route('documents.store', $course) }}" enctype="multipart/form-data" class="card mb-6 p-6 space-y-4">
                @csrf
                <label id="drop" class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-gray-300 bg-slate-50 p-8 transition hover:border-brand-400 hover:bg-brand-50">
                    <svg class="h-10 w-10 text-brand-500" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path d="M12 16V4m0 0-4 4m4-4 4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
                    <span class="mt-2 font-medium text-gray-700">Kéo thả file vào đây hoặc bấm để chọn</span>
                    <span class="mt-1 text-xs text-gray-400">PDF có lớp chữ, DOCX, PPTX (đọc cả ghi chú slide), TXT, MD · tối đa {{ config('services.ai.max_upload_mb') }} MB</span>
                    <span id="file-name" class="mt-2 text-sm font-semibold text-brand-700"></span>
                    <span id="file-error" class="mt-1 text-xs font-medium text-red-600"></span>
                    <input type="file" name="file" id="file" class="hidden" accept=".pdf,.docx,.pptx,.txt,.md" required>
                </label>
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div class="w-full max-w-xs">
                        <label class="label" for="chapter">Chương / Chủ đề (không bắt buộc)</label>
                        <input id="chapter" name="chapter" maxlength="120" value="{{ old('chapter') }}" placeholder="VD: Chương 3 - Sắp xếp" class="input w-full">
                    </div>
                    <button class="btn-primary">Tải lên và xử lý</button>
                </div>
            </form>

            <form method="GET" action="{{ route('documents.index', $course) }}" class="mb-4 flex items-center gap-3">
                <input name="q" value="{{ $search }}" placeholder="Tìm tên tài liệu hoặc chương..." class="input w-full max-w-sm">
                <button class="btn-light">Tìm</button>
                @if ($search !== '')
                    <a href="{{ route('documents.index', $course) }}" class="text-sm text-gray-500 hover:underline">Xóa lọc</a>
                @endif
            </form>

            <div class="card overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-3">Tài liệu</th>
                            <th class="px-4 py-3">Người tải</th>
                            <th class="px-4 py-3">Dung lượng</th>
                            <th class="px-4 py-3">Trạng thái</th>
                            <th class="px-4 py-3 text-right">Số đoạn</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse ($documents as $d)
                            <tr data-doc="{{ $d->id }}" class="hover:bg-slate-50 {{ $d->is_active ? '' : 'opacity-60' }}">
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-3">
                                        <span class="rounded-md bg-brand-50 px-2 py-1 text-[10px] font-bold uppercase text-brand-700">{{ $d->file_type }}</span>
                                        <div>
                                            <div class="font-medium text-gray-800">{{ $d->original_name }}</div>
                                            <div class="text-xs text-gray-400">
                                                @if ($d->chapter)<span class="text-brand-600 font-medium">{{ $d->chapter }}</span> · @endif
                                                {{ $d->created_at->format('d/m/Y H:i') }}
                                                @if (! $d->is_active) · <span class="font-semibold text-amber-700">Đang tạm ẩn</span> @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-gray-600">{{ $d->uploader?->name ?? 'Tài khoản đã xóa' }}</td>
                                <td class="px-4 py-3 text-gray-600 tabular-nums">{{ $d->file_size > 0 ? number_format($d->file_size / 1024, 0, ',', '.').' KB' : '—' }}</td>
                                <td class="px-4 py-3"><span class="status" data-status="{{ $d->status }}" title="{{ $d->error_message }}"></span></td>
                                <td class="chunks px-4 py-3 text-right tabular-nums">{{ $d->num_chunks }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right space-x-2">
                                    <a href="{{ route('documents.download', $d) }}" class="font-medium text-gray-600 hover:underline">Tải về</a>
                                    <form method="POST" action="{{ route('documents.toggle', $d) }}" class="inline">
                                        @csrf @method('PATCH')
                                        <button class="font-medium text-amber-700 hover:underline">{{ $d->is_active ? 'Ẩn' : 'Hiện' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('documents.reindex', $d) }}" class="inline">
                                        @csrf
                                        <button class="font-medium text-brand-600 hover:underline">{{ $d->status === 'failed' ? 'Thử lại' : 'Xử lý lại' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('documents.destroy', $d) }}" class="inline"
                                          onsubmit="return confirm('Xóa tài liệu và toàn bộ đoạn đã lập chỉ mục?')">
                                        @csrf @method('DELETE')
                                        <button class="font-medium text-red-600 hover:underline">Xóa</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-5 py-10 text-center text-gray-400">Chưa có tài liệu. Hãy tải lên giáo trình hoặc slide bài giảng đầu tiên.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if ($course)
        <script>
            const LABELS = {
                pending: ['Chờ xử lý', 'bg-gray-100 text-gray-700'],
                processing: ['Đang xử lý...', 'bg-amber-100 text-amber-800'],
                ready: ['Sẵn sàng', 'bg-accent-100 text-accent-700'],
                failed: ['Lỗi', 'bg-red-100 text-red-700'],
            };
            const ALLOWED_EXT = ['pdf', 'docx', 'pptx', 'txt', 'md'];
            function paint(el, status) {
                const [text, cls] = LABELS[status] || [status, ''];
                el.dataset.status = status;
                el.textContent = text;
                el.className = 'status rounded-full px-2.5 py-1 text-xs font-semibold ' + cls;
            }
            document.querySelectorAll('.status').forEach((el) => paint(el, el.dataset.status));

            // Hỏi trạng thái mỗi 3 giây khi còn tài liệu đang xử lý; có try/catch để không dừng polling khi mạng chập chờn
            async function poll() {
                const busy = [...document.querySelectorAll('.status')].some((el) => ['pending', 'processing'].includes(el.dataset.status));
                if (!busy) return;
                try {
                    const res = await fetch('{{ route('documents.status', $course) }}', { headers: { Accept: 'application/json' } });
                    if (res.ok) {
                        const list = await res.json();
                        let ready = 0, chunks = 0;
                        for (const d of list) {
                            if (d.status === 'ready' && d.is_active) ready++;
                            if (d.is_active) chunks += Number(d.num_chunks || 0);
                            const row = document.querySelector(`[data-doc="${d.id}"]`);
                            if (!row) continue;
                            paint(row.querySelector('.status'), d.status);
                            row.querySelector('.status').title = d.error_message || '';
                            row.querySelector('.chunks').textContent = d.num_chunks;
                        }
                        document.getElementById('stat-total').textContent = list.length;
                        document.getElementById('stat-ready').textContent = ready;
                        document.getElementById('stat-chunks').textContent = chunks;
                    }
                } catch (_) { /* thử lại ở nhịp tiếp theo */ }
                setTimeout(poll, 3000);
            }
            setTimeout(poll, 3000);

            const input = document.getElementById('file');
            const drop = document.getElementById('drop');
            const errBox = document.getElementById('file-error');
            input.addEventListener('change', () => {
                errBox.textContent = '';
                const f = input.files[0];
                const maxMb = {{ config('services.ai.max_upload_mb') }};
                if (f) {
                    const ext = (f.name.split('.').pop() || '').toLowerCase();
                    if (!ALLOWED_EXT.includes(ext)) {
                        errBox.textContent = 'Định dạng không hỗ trợ. Chỉ nhận PDF, DOCX, PPTX, TXT, MD.';
                        input.value = '';
                    } else if (f.size > maxMb * 1024 * 1024) {
                        errBox.textContent = `File vượt quá giới hạn tối đa ${maxMb} MB.`;
                        input.value = '';
                    }
                }
                document.getElementById('file-name').textContent = input.files[0]?.name || '';
            });
            drop.addEventListener('dragover', (e) => { e.preventDefault(); drop.classList.add('border-brand-500'); });
            drop.addEventListener('dragleave', () => drop.classList.remove('border-brand-500'));
            drop.addEventListener('drop', (e) => {
                e.preventDefault();
                drop.classList.remove('border-brand-500');
                input.files = e.dataTransfer.files;
                input.dispatchEvent(new Event('change'));
            });
        </script>
    @endif
</x-app-layout>
