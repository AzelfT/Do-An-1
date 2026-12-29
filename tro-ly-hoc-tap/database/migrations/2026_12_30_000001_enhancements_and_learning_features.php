<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Mã số sinh viên (MSSV) trên bảng users
        Schema::table('users', function (Blueprint $table) {
            $table->string('student_code', 30)->nullable()->unique()->after('name');
        });

        // 2. Bổ sung metadata, trạng thái ẩn/hiện và bản tóm tắt AI cho documents
        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedBigInteger('file_size')->default(0)->after('file_type');
            $table->boolean('is_active')->default(true)->after('status');
            $table->string('chapter', 120)->nullable()->after('original_name');
            $table->mediumText('summary')->nullable()->after('error_message');
        });

        // 3. Liên kết câu trả lời assistant với câu hỏi user gốc
        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('conversation_id')
                ->constrained('messages')->nullOnDelete();
        });

        // 4. Sổ tay câu hỏi / lưu câu trả lời quan trọng cho sinh viên
        Schema::create('bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'message_id']);
        });

        // 5. Bài luyện tập trắc nghiệm AI (sinh viên & giảng viên)
        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->enum('difficulty', ['easy', 'medium', 'hard'])->default('medium');
            $table->unsignedTinyInteger('total_questions')->default(0);
            $table->unsignedTinyInteger('score')->nullable();
            $table->longText('questions_json');
            $table->text('answers_json')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['course_id', 'user_id']);
        });

        // 6. Thông báo học tập trong môn do giảng viên / quản trị viên đăng
        Schema::create('course_announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->text('content');
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();
            $table->index(['course_id', 'is_pinned']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_announcements');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('bookmarks');
        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['file_size', 'is_active', 'chapter', 'summary']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['student_code']);
            $table->dropColumn('student_code');
        });
    }
};
