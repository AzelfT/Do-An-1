<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Thông báo học tập, nhắc ôn tập trong môn do giảng viên / quản trị viên đăng. */
class CourseAnnouncement extends Model
{
    protected $fillable = ['course_id', 'user_id', 'title', 'content', 'is_pinned'];

    protected $casts = ['is_pinned' => 'boolean'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
