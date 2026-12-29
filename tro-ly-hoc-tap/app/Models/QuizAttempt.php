<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lần làm / bộ câu hỏi trắc nghiệm ôn tập AI từ tài liệu môn học. */
class QuizAttempt extends Model
{
    protected $fillable = [
        'user_id', 'course_id', 'document_id', 'title', 'difficulty',
        'total_questions', 'score', 'questions_json', 'answers_json', 'completed_at',
    ];

    protected $casts = [
        'questions_json' => 'array',
        'answers_json' => 'array',
        'completed_at' => 'datetime',
        'total_questions' => 'integer',
        'score' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    public function percentage(): ?float
    {
        if (! $this->isCompleted() || $this->total_questions === 0) {
            return null;
        }

        return round(($this->score / $this->total_questions) * 100, 1);
    }
}
