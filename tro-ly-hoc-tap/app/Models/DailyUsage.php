<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Số câu hỏi mỗi người đã gửi trong ngày (NFR09). */
class DailyUsage extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'day', 'questions'];

    public static function today(User $user): int
    {
        return (int) static::where('user_id', $user->id)->where('day', today()->toDateString())->value('questions');
    }

    public static function record(User $user): void
    {
        static::upsert(
            [['user_id' => $user->id, 'day' => today()->toDateString(), 'questions' => 1]],
            ['user_id', 'day'],
            ['questions' => \Illuminate\Support\Facades\DB::raw('daily_usages.questions + 1')],
        );
    }
}
