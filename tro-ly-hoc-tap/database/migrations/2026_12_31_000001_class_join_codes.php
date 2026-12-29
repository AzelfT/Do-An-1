<?php

use App\Models\Course;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sinh viên vào lớp bằng mã tham gia; tài khoản được cấp phải đổi mật khẩu ở lần đăng nhập đầu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('join_code', 12)->nullable()->unique()->after('code'); // NULL = lớp đang đóng, không nhận thêm sinh viên
        });
        foreach (DB::table('courses')->pluck('id') as $id) {
            DB::table('courses')->where('id', $id)->update(['join_code' => Course::newJoinCode()]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false)->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('must_change_password');
        });
        Schema::table('courses', function (Blueprint $table) {
            $table->dropUnique(['join_code']);
            $table->dropColumn('join_code');
        });
    }
};
