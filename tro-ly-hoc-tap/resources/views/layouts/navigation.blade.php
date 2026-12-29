@php
    $user = auth()->user();
    $roleLabel = ['admin' => 'Quản trị viên', 'lecturer' => 'Giảng viên', 'student' => 'Sinh viên'][$user->role] ?? '';
@endphp
<div x-show="menu" x-cloak x-transition.opacity @click="menu = false" class="fixed inset-0 z-30 bg-brand-900/50 lg:hidden"></div>
<aside class="fixed inset-y-0 left-0 z-40 flex w-60 -translate-x-full flex-col bg-brand-800 transition-transform lg:translate-x-0" :class="menu && '!translate-x-0'" @keydown.escape.window="menu = false">
    <a href="{{ route('dashboard') }}" class="flex items-center gap-3 px-5 py-5">
        <img src="{{ asset('images/logo-vlute.png') }}" alt="Logo VLUTE" class="h-10 w-10 rounded-lg bg-white p-0.5">
        <span class="leading-tight">
            <span class="block font-bold text-white">Trợ lý học tập ảo</span>
            <span class="block text-xs text-brand-200">Khoa CNTT, VLUTE</span>
        </span>
    </a>

    <nav aria-label="Menu chính" class="flex-1 space-y-5 overflow-y-auto px-3 pb-4 pt-1">
        @include('layouts.nav-links')
    </nav>

    <div class="flex items-center gap-1 border-t border-white/10 p-3">
        <a href="{{ route('profile.edit') }}" class="min-w-0 flex-1 rounded-lg px-3 py-2 leading-tight hover:bg-white/10" title="Hồ sơ và mật khẩu">
            <span class="block truncate text-sm font-semibold text-white">{{ $user->name }}</span>
            <span class="block truncate text-xs text-brand-200">{{ $user->student_code ? 'MSSV '.$user->student_code : $roleLabel }}</span>
        </a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="rounded-lg p-2 text-brand-200 hover:bg-white/10 hover:text-white" aria-label="Đăng xuất" title="Đăng xuất"><x-icon name="logout" /></button>
        </form>
    </div>
</aside>
