{{-- Vào lớp bằng mã tham gia do giảng viên cấp --}}
<form method="POST" action="{{ route('courses.join') }}" {{ $attributes->merge(['class' => 'flex gap-2']) }}>
    @csrf
    <label class="sr-only" for="join_code">Mã tham gia lớp</label>
    <input id="join_code" name="join_code" value="{{ old('join_code') }}" required maxlength="20" autocomplete="off" spellcheck="false" placeholder="Mã lớp, ví dụ K7M3QP" class="input min-w-0 flex-1 font-semibold uppercase placeholder:font-normal placeholder:normal-case">
    <button class="btn-primary">Vào lớp</button>
</form>
