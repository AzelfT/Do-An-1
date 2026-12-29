{{-- Trang mở ra từ link trong email: $user là tài khoản vừa xác minh, null khi link sai hoặc hết hạn --}}
<x-guest-layout>
    @if ($user)
        <span class="grid h-12 w-12 place-items-center rounded-full bg-accent-50 text-accent-700"><x-icon name="check" /></span>
        <h2 class="mt-4 text-3xl font-bold">Xác minh email thành công</h2>
        <p class="mt-2 text-slate-600">Tài khoản <span class="font-semibold text-slate-800">{{ $user->email }}</span> đã dùng được.</p>
        @if (auth()->id() === $user->id)
            <a href="{{ route('dashboard') }}" class="btn-primary mt-6 w-full justify-center py-2.5">Vào trang Tổng quan</a>
        @elseif (auth()->check())
            <p class="mt-6 text-sm text-slate-600">Trình duyệt này đang đăng nhập tài khoản {{ auth()->user()->email }}. Hãy đăng xuất rồi đăng nhập bằng tài khoản vừa xác minh.</p>
            <a href="{{ route('dashboard') }}" class="link mt-2 inline-block text-sm">Tiếp tục với tài khoản đang đăng nhập</a>
        @else
            <a href="{{ route('login') }}" class="btn-primary mt-6 w-full justify-center py-2.5">Đăng nhập</a>
        @endif
    @else
        <span class="grid h-12 w-12 place-items-center rounded-full bg-red-50 text-red-600"><x-icon name="alert" /></span>
        <h2 class="mt-4 text-3xl font-bold">Liên kết xác minh không còn dùng được</h2>
        <p class="mt-2 text-slate-600">Liên kết đã quá {{ config('auth.verification.expire', 60) }} phút hoặc bị cắt mất một phần. Hãy đăng nhập rồi bấm <span class="font-semibold">Gửi lại email xác minh</span>.</p>
        <a href="{{ route('login') }}" class="btn-primary mt-6 w-full justify-center py-2.5">Đăng nhập</a>
    @endif
</x-guest-layout>
