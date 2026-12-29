<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Đánh giá câu trả lời từ 1 đến 5 sao, kèm góp ý tùy chọn (FR06). */
class Feedback extends Model
{
    const UPDATED_AT = null;

    protected $table = 'feedbacks';

    protected $fillable = ['message_id', 'user_id', 'rating', 'comment'];

    protected $casts = ['rating' => 'integer'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
