<x-app-layout>
    <x-slot name="title">Cấu hình</x-slot>
    <div class="max-w-3xl">
        <x-page-header title="Cấu hình trợ lý" subtitle="Các tham số tìm kiếm và trả lời, áp dụng ngay cho câu hỏi tiếp theo của mọi môn." />
        <x-flash />

        <section class="panel mb-8 p-6">
            <h2 class="panel-title flex items-center gap-2.5"><span class="h-2.5 w-2.5 rounded-full {{ $health ? 'bg-accent-500' : 'bg-red-500' }}"></span> AI Service {{ $health ? 'đang chạy' : 'không phản hồi' }}</h2>
            @if ($health)
                <dl class="mt-4 grid gap-x-8 gap-y-3 text-sm sm:grid-cols-2">
                    @foreach ([
                        ['Mô hình trả lời', $health['llm_model'] ?? 'không rõ'],
                        ['Mô hình embedding', $health['embed_model'] ?? 'không rõ'],
                        ['Nơi lưu vector', ($health['vector_store'] ?? 'chroma') === 'mysql' ? 'MySQL' : 'ChromaDB'],
                        ['Số vector', $health['vectors'] ?? 0],
                        ['Xếp hạng lại (rerank)', ($health['rerank'] ?? false) ? 'Bật' : 'Tắt'],
                        ['Ngưỡng tương đồng', $health['vector_min_score'] ?? 0],
                    ] as [$k, $v])
                        <div class="flex justify-between gap-4 border-b border-slate-100 pb-2"><dt class="text-slate-500">{{ $k }}</dt><dd class="min-w-0 text-right [overflow-wrap:anywhere] font-medium text-slate-800">{{ $v }}</dd></div>
                    @endforeach
                </dl>
                @if (($health['in_sync'] ?? null) === false)
                    <p class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">Kho vector đang lệch với CSDL: {{ $health['vectors'] }} vector, {{ $health['db_chunks'] }} đoạn. Vào trang Tài liệu bấm “Xử lý lại” cho các tài liệu của môn bị ảnh hưởng.</p>
                @endif
            @else
                <p class="mt-2 text-sm text-slate-600">Không kết nối được {{ config('services.ai.url') }}. Sinh viên chưa hỏi được cho tới khi service chạy lại. {{ config('services.ai.chunk_store') === 'website' ? 'Hãy đợi một phút rồi tải lại trang; nếu vẫn lỗi, xem nhật ký của project AI Service trên Vercel.' : 'Hãy đóng cửa sổ mo-app.bat rồi mở lại, hoặc chạy start-ai-service.bat nếu dùng Laragon.' }}</p>
            @endif
        </section>

        <form method="POST" action="{{ route('admin.settings.update') }}" class="panel p-6">
            @csrf @method('PUT')
            <div class="divide-y divide-slate-100">
                @foreach ([
                    ['rag_daily_limit', 'rag.daily_limit', 'Lượt AI mỗi người mỗi ngày', 'Tính cả hỏi đáp, tóm tắt, gợi ý và tạo đề. Để 0 là không giới hạn.', 0, 1000, 1],
                    ['rag_top_k', 'rag.top_k', 'Số đoạn lấy ở mỗi cách tìm', 'Tìm theo nghĩa và theo từ khóa mỗi bên lấy chừng này đoạn trước khi trộn.', 1, 50, 1],
                    ['rag_top_n', 'rag.top_n', 'Số đoạn gửi cho Gemini', 'Nhiều đoạn thì đủ ý hơn nhưng chậm và tốn token hơn.', 1, 10, 1],
                    ['rag_history_messages', 'rag.history_messages', 'Số tin nhắn cũ gửi kèm', 'Giúp trợ lý hiểu câu hỏi nối tiếp như “còn cách kia thì sao”.', 0, 20, 1],
                    ['rag_temperature', 'rag.temperature', 'Nhiệt độ', 'Từ 0 đến 1. Thấp thì bám sát tài liệu, cao thì diễn đạt phóng khoáng hơn.', 0, 1, 0.1],
                ] as [$name, $key, $label, $help, $min, $max, $step])
                    <div class="flex flex-wrap items-center justify-between gap-x-8 gap-y-2 py-4 first:pt-0">
                        <div class="min-w-0 flex-1 basis-72"><label class="font-medium text-slate-800" for="{{ $name }}">{{ $label }}</label><p class="text-[13px] text-slate-500">{{ $help }}</p></div>
                        <input id="{{ $name }}" name="{{ $name }}" type="number" required min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" value="{{ old($name, $values[$key]) }}" class="input w-28 text-right tabular-nums">
                    </div>
                @endforeach
            </div>
            <div class="mt-2">
                <label class="font-medium text-slate-800" for="rag_system_prompt">Chỉ dẫn riêng cho trợ lý</label>
                <p class="text-[13px] text-slate-500">Để trống thì dùng chỉ dẫn mặc định.</p>
                <textarea id="rag_system_prompt" name="rag_system_prompt" rows="5" maxlength="4000" class="input mt-2 w-full">{{ old('rag_system_prompt', $values['rag.system_prompt']) }}</textarea>
            </div>
            <button class="btn-primary mt-5">Lưu cấu hình</button>
        </form>
    </div>
</x-app-layout>
