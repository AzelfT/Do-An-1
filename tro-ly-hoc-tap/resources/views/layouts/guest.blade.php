{{-- Khung trang trước đăng nhập; slot "aside" thay phần minh họa bên trái --}}
<!DOCTYPE html>
<html lang="vi">
    <head>
        @include('layouts.head')
    </head>
    <body class="font-sans antialiased">
        <div class="grid min-h-screen bg-white lg:grid-cols-[1.1fr_1fr]" {{ $attributes }}>
            <aside class="o-ly hidden flex-col justify-between border-r border-slate-200 p-12 lg:flex">
                <div class="flex items-center gap-4">
                    <img src="{{ asset('images/logo-vlute.png') }}" alt="Logo VLUTE" class="h-14 w-14">
                    <div class="leading-snug">
                        <div class="font-semibold text-brand-900">Trường Đại học Công nghệ Kỹ thuật Vĩnh Long</div>
                        <div class="text-sm text-slate-500">Khoa Công nghệ Thông tin</div>
                    </div>
                </div>

                <div class="my-10 w-full max-w-xl">
                    @isset($aside)
                        {{ $aside }}
                    @else
                        <h1 class="text-4xl font-bold leading-[1.15]">Hỏi giáo trình, nhận câu trả lời kèm đúng dòng được trích.</h1>
                        <figure class="mt-10 space-y-5">
                            <p class="ms-auto w-fit max-w-[85%] rounded-xl bg-brand-600 px-4 py-2.5 text-white">Trường hợp xấu nhất của Quick Sort là bao nhiêu?</p>
                            <p class="text-[17px] leading-relaxed text-slate-800">Độ phức tạp xấu nhất là O(n²), xảy ra khi mảng đã sắp xếp và luôn chọn phần tử đầu làm chốt <span class="cite">[1]</span></p>
                            <blockquote class="border-l-2 border-slate-300 bg-white/80 py-1 ps-4 text-slate-600">
                                Quick Sort chọn một chốt rồi chia mảng làm hai phần. <span class="marked text-slate-900">Khi mảng đã có thứ tự và chốt là phần tử đầu, thuật toán suy biến thành O(n²).</span> Chọn chốt ngẫu nhiên giúp tránh trường hợp này.
                                <footer class="mt-1.5 text-sm text-slate-500">[1] Bài giảng Cấu trúc dữ liệu, trang 24</footer>
                            </blockquote>
                        </figure>
                    @endisset
                </div>

                <p class="text-sm text-slate-500">Đồ án 1: ứng dụng RAG và mô hình ngôn ngữ lớn</p>
            </aside>

            <main class="flex flex-col justify-center px-6 py-12 sm:px-12">
                <div class="mx-auto w-full max-w-md">
                    <div class="mb-8 flex items-center gap-3 lg:hidden">
                        <img src="{{ asset('images/logo-vlute.png') }}" alt="Logo VLUTE" class="h-12 w-12">
                        <div class="leading-tight">
                            <div class="font-bold text-brand-900">Trợ lý học tập ảo</div>
                            <div class="text-sm text-slate-500">Khoa CNTT, VLUTE</div>
                        </div>
                    </div>
                    {{ $slot }}
                </div>
            </main>
        </div>
    </body>
</html>
