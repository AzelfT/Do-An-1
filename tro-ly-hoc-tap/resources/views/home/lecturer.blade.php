<x-app-layout>
    <x-slot name="title">Tổng quan</x-slot>
    <x-page-header title="Lớp của tôi" :subtitle="$courses->isEmpty() ? null : 'Gửi mã tham gia cho sinh viên, tải tài liệu lên và xem trợ lý còn thiếu gì.'" />
    <x-flash />

    @if ($courses->isEmpty())
        <div class="panel"><x-empty icon="course" title="Bạn chưa được phân công môn nào">Quản trị viên tạo môn học và phân công giảng viên. Khi được phân công, lớp của bạn sẽ hiện ở đây.</x-empty></div>
    @else
        <div class="grid gap-7 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($courses as $c)
                <x-notebook :course="$c" :rows="['Môn' => $c->name, 'Sĩ số' => $c->students_count.' sinh viên', 'Mã vào lớp' => $c->join_code ?? 'đang đóng']">
                    <a href="{{ route('documents.index', $c) }}" class="rounded-lg bg-white px-3.5 py-1.5 font-semibold text-slate-900 hover:bg-marker">{{ $c->ready_docs_count ? $c->ready_docs_count.' tài liệu' : 'Tải tài liệu lên' }}</a>
                    <a href="{{ route('courses.members.index', $c) }}" class="underline-offset-4 hover:underline">Sinh viên</a>
                    <a href="{{ route('analytics.show', $c) }}" class="underline-offset-4 hover:underline">Thống kê</a>
                    @if ($c->failed_docs_count)<span class="badge bg-red-100 text-red-800">{{ $c->failed_docs_count }} tài liệu lỗi</span>@endif
                </x-notebook>
            @endforeach
        </div>

        <section class="mt-12">
            <h2 class="text-lg font-semibold">Tài liệu còn thiếu gì</h2>
            <p class="mb-3 mt-1 text-sm text-slate-500">Các câu sinh viên hỏi gần đây mà trợ lý không tìm thấy trong tài liệu.</p>
            <ul class="panel divide-y divide-slate-100">
                @forelse ($unanswered as $m)
                    <li><a href="{{ route('analytics.show', $m->conversation->course) }}#chua-tra-loi" class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50">
                        <x-course-tag :course="$m->conversation->course" />
                        <span class="min-w-0 flex-1 truncate text-slate-800">{{ $m->parent?->content ?? $m->rewritten_query }}</span>
                        <span class="hidden shrink-0 text-[13px] text-slate-500 sm:inline">{{ $m->created_at->diffForHumans() }}</span>
                    </a></li>
                @empty
                    <li><x-empty icon="check" title="Chưa có câu nào bị bỏ trống">Khi sinh viên hỏi điều tài liệu chưa nói tới, câu hỏi sẽ hiện ở đây.</x-empty></li>
                @endforelse
            </ul>
        </section>
    @endif
</x-app-layout>
