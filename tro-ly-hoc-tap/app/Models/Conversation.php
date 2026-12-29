<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $fillable = ['user_id', 'course_id', 'title'];

    /** Chỉ hội thoại của sinh viên: thống kê không tính lượt giảng viên và quản trị viên hỏi thử. */
    public function scopeOfStudents(Builder $query): void
    {
        $query->whereHas('user', fn ($q) => $q->where('role', 'student'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }
}
