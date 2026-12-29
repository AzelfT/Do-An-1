<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    protected $fillable = ['code', 'join_code', 'name', 'description'];

    protected static function booted(): void
    {
        static::creating(fn (Course $c) => $c->join_code ??= static::newJoinCode());
    }

    /** Mã tham gia 6 ký tự, bỏ các ký tự dễ đọc nhầm (0/O, 1/I/L). */
    public static function newJoinCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (static::where('join_code', $code)->exists());

        return $code;
    }

    /** Người dùng có thể gõ chữ thường, thêm khoảng trắng hoặc dấu gạch khi nhập mã. */
    public static function normalizeJoinCode(?string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', (string) $code));
    }

    public static function findByJoinCode(?string $code): ?self
    {
        $code = static::normalizeJoinCode($code);

        return $code === '' ? null : static::where('join_code', $code)->first();
    }

    /** Thêm sinh viên vào lớp; trả về false nếu đã ở trong lớp. */
    public function enroll(User $student): bool
    {
        return count($this->users()->syncWithoutDetaching([$student->id => ['role_in_course' => 'student']])['attached']) > 0;
    }

    /** Màu bìa vở của môn, cố định theo id (các lớp cover-0…cover-5 nằm trong app.css). */
    public function cover(): string
    {
        return ['cover-0', 'cover-1', 'cover-2', 'cover-3', 'cover-4', 'cover-5'][$this->id % 6];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role_in_course')->withTimestamps();
    }

    public function students(): BelongsToMany
    {
        return $this->users()->wherePivot('role_in_course', 'student');
    }

    public function lecturers(): BelongsToMany
    {
        return $this->users()->wherePivot('role_in_course', 'lecturer');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(CourseAnnouncement::class)->latest('is_pinned')->latest();
    }

    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
