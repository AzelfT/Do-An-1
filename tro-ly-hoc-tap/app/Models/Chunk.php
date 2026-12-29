<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Đoạn tài liệu do AI Service ghi vào (CHUNK_STORE=website thì ChunkStore ghi); model này chỉ để đọc và hiển thị trích dẫn. */
class Chunk extends Model
{
    const UPDATED_AT = null;

    protected $guarded = [];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
