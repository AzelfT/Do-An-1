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
            @php
                $count = $documents->count();
                $ready = $documents->where('status', 'ready')->count();
                $chunks = $documents->sum('num_chunks');
            @endphp
            <div class="mb-6 grid gap-4 sm:grid-cols-3">
                @foreach ([['Tổng số tài liệu', $count, 'text-brand-700'], ['Sẵn sàng để hỏi đáp', $ready, 'text-accent-600'], ['Số đoạn đã lập chỉ mục', $chunks, 'text-sky-600']] as [$label, $value, $color])
                    <div class="card p-5">
                        <div class="text-sm text-gray-500">{{ $label }}</div>
                        <div class="mt-1 text-3xl font-bold {{ $color }}">{{ $value }}</div>
                    </div>
                @endforeach
            </div>

            <form method="POST" action="{{ route('documents.store', $course) }}" enctype="multipart/form-data" class="card mb-6 p-6">
                @csrf
                <label id="drop" class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-gray-300 bg-slate-50 p-8 transition hover:border-brand-400 hover:bg-brand-50">
                    <svg class="h-10 w-10 text-brand-500" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path d="M12 16V4m0 0-4 4m4-4 4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
                    <span class="mt-2 font-medium text-gray-700">Kéo thả file vào đây hoặc bấm để chọn</span>
                    <span class="mt-1 text-xs text-gray-400">PDF có lớp chữ, DOCX, PPTX, TXT, MD · tối đa {{ config('services.ai.max_upload_mb') }} MB</span>
                    <span id="file-name" class="mt-2 text-sm font-semibold text-brand-700"></span>
                    <input type="file" name="file" id="file" class="hidden" accept=".pdf,.docx,.pptx,.txt,.md" required>
                </label>
                <div class="mt-4 flex justify-end">
                    <button class="btn-primary">Tải lên và xử lý</button>
                </div>
            </form>

            <div class="card overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-3">Tên file</th>
                            <th class="px-5 py-3">Người tải</th>
                            <th class="px-5 py-3">Ngày tải</th>
                            <th class="px-5 py-3">Trạng thái</th>
                            <th class="px-5 py-3 text-right">Số đoạn</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse ($documents as $d)
                            <tr data-doc="{{ $d->id }}" class="hover:bg-slate-50">
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-3">
                                        <span class="rounded-md bg-brand-50 px-2 py-1 text-[10px] font-bold uppercase text-brand-700">{{ $d->file_type }}</span>
                                        <span class="font-medium text-gray-800">{{ $d->original_name }}</span>
                                    </div>
                                </td>
                                <td class="px-5 py-3 text-gray-600">{{ $d->uploader?->name ?? 'Tài khoản đã xóa' }}</td>
                                <td class="px-5 py-3 text-gray-600">{{ $d->created_at->format('d/m/Y H:i') }}</td>
                                <td class="px-5 py-3"><span class="status" data-status="{{ $d->status }}" title="{{ $d->error_message }}"></span></td>
                                <td class="chunks px-5 py-3 text-right">{{ $d->num_chunks }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right">
                                    <form method="POST" action="{{ route('documents.reindex', $d) }}" class="inline">
                                        @csrf
                                        <button class="font-medium text-brand-600 hover:underline">Xử lý lại</button>
                                    </form>
                                    <form method="POST" action="{{ route('documents.destroy', $d) }}" class="ms-3 inline" onsubmit="return confirm('Xóa tài liệu và toàn bộ đoạn đã lập chỉ mục?')">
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
            function paint(el, status) {
                const [text, cls] = LABELS[status] || [status, ''];
                el.dataset.status = status;
                el.textContent = text;
                el.className = 'status rounded-full px-2.5 py-1 text-xs font-semibold ' + cls;
            }
            document.querySelectorAll('.status').forEach((el) => paint(el, el.dataset.status));

            // Hỏi trạng thái mỗi 3 giây khi còn tài liệu đang xử lý
            async function poll() {
                const busy = [...document.querySelectorAll('.status')].some((el) => ['pending', 'processing'].includes(el.dataset.status));
                if (!busy) return;
                const res = await fetch('{{ route('documents.status', $course) }}', { headers: { Accept: 'application/json' } });
                if (res.ok) {
                    for (const d of await res.json()) {
                        const row = document.querySelector(`[data-doc="${d.id}"]`);
                        if (!row) continue;
                        paint(row.querySelector('.status'), d.status);
                        row.querySelector('.status').title = d.error_message || '';
                        row.querySelector('.chunks').textContent = d.num_chunks;
                    }
                }
                setTimeout(poll, 3000);
            }
            setTimeout(poll, 3000);

            const input = document.getElementById('file');
            const drop = document.getElementById('drop');
            input.addEventListener('change', () => {
                const f = input.files[0];
                const maxMb = {{ config('services.ai.max_upload_mb') }};
                if (f && f.size > maxMb * 1024 * 1024) { alert(`File tối đa ${maxMb} MB.`); input.value = ''; }
                document.getElementById('file-name').textContent = input.files[0]?.name || '';
            });
            drop.addEventListener('dragover', (e) => { e.preventDefault(); drop.classList.add('border-brand-500'); });
            drop.addEventListener('dragleave', () => drop.classList.remove('border-brand-500'));
            drop.addEventListener('drop', (e) => {
                e.preventDefault();
                input.files = e.dataTransfer.files;
                input.dispatchEvent(new Event('change'));
            });
        </script>
    @endif
</x-app-layout>
