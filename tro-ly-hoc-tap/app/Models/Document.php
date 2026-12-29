<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    protected $fillable = [
        'course_id', 'uploaded_by', 'original_name', 'chapter', 'file_path', 'file_type',
        'file_size', 'file_hash', 'status', 'is_active', 'error_message', 'summary', 'num_chunks',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'file_size' => 'integer',
    ];

    /** Đang xử lý thật sự; quá 20 phút không đổi trạng thái thì coi như bị ngắt giữa chừng và cho xử lý lại. */
    public function isBusy(): bool
    {
        return in_array($this->status, ['pending', 'processing'], true) && $this->updated_at?->gt(now()->subMinutes(20));
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(Chunk::class);
    }
}
