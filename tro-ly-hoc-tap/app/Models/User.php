<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** Tài khoản tự đăng ký phải xác minh email mới dùng được hệ thống. */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'student_code',
        'email',
        'password',
        'must_change_password',
        'role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class)->withPivot('role_in_course')->withTimestamps();
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(Bookmark::class);
    }

    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isLecturer(): bool
    {
        return $this->role === 'lecturer';
    }

    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    /** Admin thấy mọi môn; người khác chỉ thấy môn được gán. */
    public function canAccessCourse(Course $course): bool
    {
        return $this->isAdmin() || $this->courses()->whereKey($course->id)->exists();
    }

    public function teaches(Course $course): bool
    {
        return $this->isAdmin() || $this->courses()->whereKey($course->id)
            ->wherePivot('role_in_course', 'lecturer')->exists();
    }

    /** Các môn được quản lý: quản trị viên mọi môn, giảng viên môn mình dạy. */
    public function teachingCourses(): Collection
    {
        return $this->isAdmin()
            ? Course::orderBy('code')->get()
            : $this->courses()->wherePivot('role_in_course', 'lecturer')->orderBy('code')->get();
    }

    /** Danh sách môn hiển thị cho người dùng. */
    public function visibleCourses()
    {
        return $this->isAdmin() ? Course::orderBy('code')->get() : $this->courses()->orderBy('code')->get();
    }
}
