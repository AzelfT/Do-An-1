<x-app-layout>
    <x-slot name="title">Cấu hình</x-slot>
    <x-slot name="header">
        <x-page-header title="Cấu hình hệ thống" subtitle="Trạng thái AI Service và tham số của pipeline RAG"
                       icon="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z" />
    </x-slot>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        <x-flash />

        <div class="card p-5">
            <div class="mb-3 font-semibold text-gray-800">Trạng thái AI Service</div>
            @if ($health)
                <div class="grid gap-3 text-sm sm:grid-cols-4">
                    @foreach ([['Trạng thái', 'Đang chạy'], ['LLM', $health['llm_model'] ?? '?'], ['Embedding', $health['embed_model'] ?? '?'], ['Số vector', $health['vectors'] ?? 0]] as [$k, $v])
                        <div class="rounded-xl bg-accent-50 px-3 py-2">
                            <div class="text-xs text-gray-500">{{ $k }}</div>
                            <div class="truncate font-semibold text-accent-700" title="{{ $v }}">{{ $v }}</div>
                        </div>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-gray-500">
                    Rerank: {{ ($health['rerank'] ?? false) ? 'bật' : 'tắt' }} ·
                    Ngưỡng cosine: {{ $health['vector_min_score'] ?? 0 }} ·
                    Lưu vector: {{ ($health['vector_store'] ?? 'chroma') === 'mysql' ? 'MySQL' : 'ChromaDB' }} ·
                    Đồng bộ chỉ mục:
                    @if (($health['in_sync'] ?? null) === true)
                        <span class="font-semibold text-accent-700">Khớp ({{ $health['vectors'] }}/{{ $health['db_chunks'] }})</span>
                    @elseif (($health['in_sync'] ?? null) === false)
                        <span class="font-semibold text-red-600">Lệch ({{ $health['vectors'] }} vector / {{ $health['db_chunks'] }} đoạn)</span>
                    @else
                        <span>—</span>
                    @endif
                </p>
            @else
                <div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">Không kết nối được AI Service tại {{ config('services.ai.url') }}. Hãy chạy start-ai-service.bat.</div>
            @endif
        </div>

        <form method="POST" action="{{ route('admin.settings.update') }}" class="card space-y-5 p-6">
            @csrf @method('PUT')
            <div class="grid gap-5 sm:grid-cols-2">
                @foreach ([
                    ['rag_top_k', 'rag.top_k', 'Top-k mỗi nhánh tìm kiếm', 1, 50, 1],
                    ['rag_top_n', 'rag.top_n', 'Số đoạn đưa vào prompt', 1, 10, 1],
                    ['rag_history_messages', 'rag.history_messages', 'Số tin nhắn lịch sử gửi kèm', 0, 20, 1],
                    ['rag_temperature', 'rag.temperature', 'Nhiệt độ LLM (0 – 1)', 0, 1, 0.1],
                    ['rag_daily_limit', 'rag.daily_limit', 'Số câu hỏi tối đa mỗi người mỗi ngày (0 = không giới hạn)', 0, 1000, 1],
                ] as [$name, $key, $label, $min, $max, $step])
                    <div>
                        <label class="label" for="{{ $name }}">{{ $label }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" type="number" required min="{{ $min }}" max="{{ $max }}" step="{{ $step }}"
                               value="{{ old($name, $values[$key]) }}" class="input w-40">
                        <span class="ms-2 text-xs text-gray-400">{{ $min }}–{{ $max }}</span>
                    </div>
                @endforeach
            </div>
            <div>
                <label class="label" for="rag_system_prompt">System prompt bổ sung (để trống dùng mặc định)</label>
                <textarea id="rag_system_prompt" name="rag_system_prompt" rows="5" maxlength="4000" class="input w-full">{{ old('rag_system_prompt', $values['rag.system_prompt']) }}</textarea>
            </div>
            <button class="btn-primary">Lưu cấu hình</button>
        </form>
    </div>
</x-app-layout>
