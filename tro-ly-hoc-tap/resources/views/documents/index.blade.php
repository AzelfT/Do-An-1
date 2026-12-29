<x-app-layout>
    <x-slot name="title">Tài liệu</x-slot>
    <x-page-header :title="$course ? 'Tài liệu môn '.$course->code : 'Tài liệu'" :subtitle="$course ? 'Trợ lý chỉ trả lời từ những tài liệu ở đây.' : null">
        <x-course-switcher :courses="$courses" :current="$course" route="documents.index" />
    </x-page-header>
    <x-flash />

    @if (! $course)
        <div class="panel"><x-empty icon="file" title="Chưa có môn nào">{{ auth()->user()->isAdmin() ? 'Tạo môn học trước rồi tải tài liệu lên.' : 'Quản trị viên sẽ phân công môn cho bạn.' }}</x-empty></div>
    @else
        <form method="POST" action="{{ route('documents.store', $course) }}" enctype="multipart/form-data" class="panel mb-8 grid gap-6 p-6 md:grid-cols-[1.4fr_1fr]" data-busy="Đang tải lên...">
            @csrf
            <label id="drop" class="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-slate-300 px-6 py-8 text-center transition-colors hover:border-brand-400 hover:bg-brand-50/50">
                <x-icon name="upload" class="h-7 w-7 text-brand-500" />
                <span class="mt-2 font-medium text-slate-800">Kéo file vào đây hoặc bấm để chọn</span>
                <span class="mt-1 text-[13px] text-slate-500">PDF có lớp chữ, DOCX, PPTX, TXT, MD, tối đa {{ config('services.ai.max_upload_mb') }} MB</span>
                <span id="file-name" class="mt-2 break-all text-sm font-semibold text-brand-700"></span>
                <span id="file-error" class="mt-1 text-[13px] font-medium text-red-700"></span>
                <input type="file" name="file" id="file" class="sr-only" accept=".pdf,.docx,.pptx,.txt,.md" required>
            </label>
            <div class="flex flex-col justify-between gap-4">
                <div>
                    <label class="label" for="chapter">Chương hoặc chủ đề <span class="font-normal text-slate-500">(không bắt buộc)</span></label>
                    <input id="chapter" name="chapter" maxlength="120" value="{{ old('chapter') }}" list="chapters" placeholder="Chương 3: Sắp xếp" class="input w-full">
                    <datalist id="chapters">@foreach ($documents->pluck('chapter')->filter()->unique() as $ch)<option value="{{ $ch }}">@endforeach</datalist>
                    <p class="hint">Tài liệu cùng chương được xếp chung trong trang Học liệu của sinh viên.</p>
                </div>
                <button class="btn-primary">Tải lên</button>
            </div>
        </form>

        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <form method="GET" action="{{ route('documents.index', $course) }}" class="flex items-center gap-2">
                <input name="q" value="{{ $search }}" placeholder="Tìm tên tài liệu hoặc chương" aria-label="Tìm tài liệu" class="input w-64">
                <button class="btn-light">Tìm</button>
                @if ($search !== '')<a href="{{ route('documents.index', $course) }}" class="link text-sm">Bỏ tìm</a>@endif
            </form>
            <p class="text-sm text-slate-500"><b id="stat-total" class="font-semibold text-slate-800">{{ $totals['count'] }}</b> tài liệu, <b id="stat-ready" class="font-semibold text-slate-800">{{ $totals['ready'] }}</b> đang dùng, <b id="stat-chunks" class="font-semibold text-slate-800">{{ $totals['chunks'] }}</b> đoạn tìm kiếm được</p>
        </div>

        <div class="panel overflow-x-auto">
            <table class="tbl">
                <thead><tr><th>Tài liệu</th><th>Trạng thái</th><th class="num">Số đoạn</th><th>Người tải</th><th><span class="sr-only">Thao tác</span></th></tr></thead>
                <tbody>
                    @forelse ($documents as $d)
                        <tr data-doc="{{ $d->id }}">
                            <td>
                                <div class="flex items-center gap-3 {{ $d->is_active ? '' : 'opacity-60' }}">
                                    <span class="flex h-10 w-8 shrink-0 items-end justify-center rounded-sm rounded-tr-xl border border-slate-300 bg-white pb-1 text-[9px] font-bold uppercase text-brand-700">{{ $d->file_type }}</span>
                                    <div class="min-w-[14rem]">
                                        <a href="{{ route('documents.download', $d) }}" class="break-words font-medium text-slate-800 hover:text-brand-700" title="Tải file gốc">{{ $d->original_name }}</a>
                                        <div class="text-[13px] text-slate-500">{{ $d->chapter ? $d->chapter.', ' : '' }}{{ $d->created_at->format('d/m/Y H:i') }}{{ $d->file_size > 0 ? ', '.number_format(max(1, $d->file_size / 1024), 0, ',', '.').' KB' : '' }}</div>
                                        <div class="doc-error text-[13px] text-red-700">{{ $d->error_message }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap"><span class="status" data-status="{{ $d->status }}"></span>@if (! $d->is_active)<span class="badge ms-1 bg-slate-200 text-slate-700">Đang ẩn</span>@endif</td>
                            <td class="chunks num">{{ $d->num_chunks }}</td>
                            <td class="text-slate-600">{{ $d->uploader?->name ?? 'Tài khoản đã xóa' }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-4 whitespace-nowrap">
                                    <form method="POST" action="{{ route('documents.toggle', $d) }}">
                                        @csrf @method('PATCH')
                                        <button class="link" title="{{ $d->is_active ? 'Sinh viên và trợ lý không dùng tài liệu này nữa cho tới khi hiện lại' : 'Cho sinh viên và trợ lý dùng lại tài liệu này' }}">{{ $d->is_active ? 'Ẩn' : 'Hiện' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('documents.reindex', $d) }}">
                                        @csrf
                                        <button class="link">{{ $d->status === 'failed' ? 'Thử lại' : 'Xử lý lại' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('documents.destroy', $d) }}" data-confirm="Xóa “{{ $d->original_name }}”? Trợ lý sẽ không trả lời từ tài liệu này nữa." data-confirm-ok="Xóa tài liệu">
                                        @csrf @method('DELETE')
                                        <button class="link-danger">Xóa</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty icon="file" :title="$search !== '' ? 'Không có tài liệu nào khớp' : 'Môn chưa có tài liệu'">{{ $search !== '' ? '' : 'Tải giáo trình hoặc slide đầu tiên lên, xử lý xong là sinh viên hỏi được ngay.' }}</x-empty></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($course)
        <script>
            const LABELS = {
                pending: ['Chờ xử lý', 'bg-slate-100 text-slate-700'],
                processing: ['Đang xử lý', 'bg-amber-100 text-amber-800'],
                ready: ['Dùng được', 'bg-accent-100 text-accent-700'],
                failed: ['Lỗi', 'bg-red-100 text-red-800'],
            };
            const ALLOWED_EXT = ['pdf', 'docx', 'pptx', 'txt', 'md'];
            function paint(el, status) {
                const [text, cls] = LABELS[status] || [status, ''];
                el.dataset.status = status;
                el.textContent = text;
                el.className = 'status badge ' + cls;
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
                            row.querySelector('.doc-error').textContent = d.error_message || '';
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
