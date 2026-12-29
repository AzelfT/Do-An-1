<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->string('original_name');
            $table->string('file_path', 500);
            $table->string('file_type', 10);
            $table->char('file_hash', 64);
            $table->enum('status', ['pending', 'processing', 'ready', 'failed'])->default('pending');
            $table->text('error_message')->nullable();
            $table->unsignedInteger('num_chunks')->default(0);
            $table->timestamps();
            $table->index(['course_id', 'file_hash']);
        });

        // Nội dung các đoạn; vector tương ứng nằm trong ChromaDB với id = chunks.id
        Schema::create('chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->unsignedInteger('page')->nullable();
            $table->string('section')->nullable();
            $table->mediumText('content');
            $table->unsignedSmallInteger('token_count')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        // SQLite (dùng khi chạy test) không có FULLTEXT
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE chunks ADD FULLTEXT INDEX ft_chunks_content (content)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chunks');
        Schema::dropIfExists('documents');
    }
};
