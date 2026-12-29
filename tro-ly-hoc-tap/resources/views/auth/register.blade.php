{{-- Nhãn vở bên trái điền theo những gì sinh viên đang gõ --}}
<x-guest-layout x-data="{ name: {{ \Illuminate\Support\Js::from(old('name', '')) }}, code: {{ \Illuminate\Support\Js::from(old('student_code', '')) }}, join: {{ \Illuminate\Support\Js::from(old('join_code', $joinCode)) }} }">
    <x-slot name="aside">
        <h1 class="text-4xl font-bold leading-[1.15]">Điền nhãn vở để vào lớp.</h1>
        <p class="mt-4 max-w-md text-[17px] text-slate-600">Mỗi tài khoản gắn với một lớp học ngay từ đầu, nên trợ lý biết phải đọc tài liệu nào cho bạn.</p>
        <div class="notebook cover-0 mt-10 max-w-md -rotate-2 !py-10 !pe-10 !ps-14">
            <div class="nhan-vo !px-6 !py-7">
                <dl class="!space-y-3">
                    <div><dt>Trường:</dt><dd>ĐHCNKT Vĩnh Long</dd></div>
                    <div><dt>Mã lớp:</dt><dd class="uppercase" x-text="join || '\u00a0'"></dd></div>
                    <div><dt>Họ và tên:</dt><dd x-text="name || '\u00a0'"></dd></div>
                    <div><dt>MSSV:</dt><dd class="uppercase" x-text="code || '\u00a0'"></dd></div>
                </dl>
            </div>
        </div>
    </x-slot>

    <h2 class="text-3xl font-bold">Đăng ký tài khoản</h2>
    <p class="mb-7 mt-2 text-slate-500">Dành cho sinh viên đã có mã tham gia lớp. Giảng viên được quản trị viên cấp tài khoản.</p>

    <form method="POST" action="{{ route('register') }}" class="space-y-5" data-busy="Đang tạo tài khoản...">
        @csrf
        <div>
            <x-input-label for="join_code" value="Mã tham gia lớp" />
            <x-text-input id="join_code" class="w-full py-2.5 font-semibold uppercase" type="text" name="join_code" x-model="join" required maxlength="20" autocomplete="off" spellcheck="false" autofocus />
            <p class="hint">Giảng viên gửi mã này cho lớp. Đăng ký xong bạn ở trong lớp luôn.</p>
            <x-input-error :messages="$errors->get('join_code')" class="mt-2" />
        </div>
        <div class="grid gap-5 sm:grid-cols-[1.5fr_1fr]">
            <div>
                <x-input-label for="name" value="Họ và tên" />
                <x-text-input id="name" class="w-full py-2.5" type="text" name="name" x-model="name" required minlength="2" maxlength="255" autocomplete="name" />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="student_code" value="MSSV" />
                <x-text-input id="student_code" class="w-full py-2.5 uppercase" type="text" name="student_code" x-model="code" required maxlength="30" pattern="[A-Za-z0-9_\-]+" title="Chữ không dấu, số, gạch ngang hoặc gạch dưới" />
                <x-input-error :messages="$errors->get('student_code')" class="mt-2" />
            </div>
        </div>
        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" class="w-full py-2.5" type="email" name="email" :value="old('email')" required maxlength="255" autocomplete="username" />
            <p class="hint">Dùng để đăng nhập và lấy lại mật khẩu.</p>
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <x-input-label for="password" :value="__('Password')" />
                <x-text-input id="password" class="w-full py-2.5" type="password" name="password" required minlength="8" autocomplete="new-password" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" title="Ít nhất 8 ký tự, gồm cả chữ và số" />
            </div>
            <div>
                <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
                <x-text-input id="password_confirmation" class="w-full py-2.5" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" />
            </div>
            <div class="sm:col-span-2 -mt-3">
                <p class="hint !mt-0">Ít nhất 8 ký tự, có cả chữ và số.</p>
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>
        </div>
        <x-primary-button class="w-full py-2.5">Đăng ký và vào lớp</x-primary-button>
    </form>
    <p class="mt-6 text-center text-sm text-slate-600">Đã có tài khoản? <a href="{{ route('login') }}" class="link">Đăng nhập</a> rồi nhập mã lớp ở trang Tổng quan.</p>
</x-guest-layout>
