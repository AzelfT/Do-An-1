<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Đánh giá 1–5 sao: chuyển dữ liệu cũ (1 = hữu ích → 5 sao, -1 = không hữu ích → 1 sao)
        DB::statement('UPDATE feedbacks SET rating = CASE WHEN rating = 1 THEN 5 WHEN rating = -1 THEN 1 ELSE rating END');

        // Trích đoạn nguồn: lưu kèm bản chụp để câu trả lời cũ không mất trích dẫn khi tài liệu được xử lý lại hay bị xóa
        Schema::table('message_sources', function (Blueprint $table) {
            $table->string('file_name')->nullable();
            $table->unsignedInteger('page')->nullable();
            $table->string('section')->nullable();
            $table->text('quote')->nullable();
        });
        DB::table('message_sources')->orderBy('id')->each(function ($s) {
            $c = DB::table('chunks')->join('documents', 'documents.id', '=', 'chunks.document_id')
                ->where('chunks.id', $s->chunk_id)->first(['documents.original_name', 'chunks.page', 'chunks.section']);
            if ($c) {
                DB::table('message_sources')->where('id', $s->id)
                    ->update(['file_name' => $c->original_name, 'page' => $c->page, 'section' => $c->section]);
            }
        });
        Schema::table('message_sources', function (Blueprint $table) {
            $table->dropForeign(['chunk_id']);
        });
        Schema::table('message_sources', function (Blueprint $table) {
            $table->unsignedBigInteger('chunk_id')->nullable()->change();
            $table->foreign('chunk_id')->references('id')->on('chunks')->nullOnDelete();
        });

        // Xóa tài khoản giảng viên không còn bị chặn bởi tài liệu họ đã tải
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['uploaded_by']);
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedBigInteger('uploaded_by')->nullable()->change();
            $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
        });

        // Bộ đếm câu hỏi theo ngày, không phụ thuộc vào hội thoại nên xóa hội thoại không đặt lại giới hạn
        Schema::create('daily_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('questions')->default(0);
            $table->unique(['user_id', 'day']);
        });

        // Hai bảng dưới chỉ dùng khi máy chủ không giữ được file (Vercel)
        Schema::create('chunk_vectors', function (Blueprint $table) {
            $table->foreignId('chunk_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('document_id')->index();
            $table->unsignedBigInteger('course_id');
            $table->string('model', 60);
            $table->binary('vector'); // float32, 768 chiều = 3 KB
            $table->index(['course_id', 'model']);
        });
        Schema::create('document_files', function (Blueprint $table) {
            $table->foreignId('document_id')->primary()->constrained()->cascadeOnDelete();
            $table->longText('content'); // nội dung file gốc, mã hóa base64
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_files');
        Schema::dropIfExists('chunk_vectors');
        Schema::dropIfExists('daily_usages');
        Schema::table('message_sources', function (Blueprint $table) {
            $table->dropColumn(['file_name', 'page', 'section', 'quote']);
        });
        DB::statement('UPDATE feedbacks SET rating = CASE WHEN rating >= 4 THEN 1 ELSE -1 END');
    }
};
