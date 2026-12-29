<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Câu trả lời AI được sinh viên lưu lại vào Sổ tay ôn tập. */
class Bookmark extends Model
{
    protected $fillable = ['user_id', 'message_id', 'note'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
