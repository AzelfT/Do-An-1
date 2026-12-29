<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Số câu hỏi mỗi người đã gửi trong ngày (NFR09). Hỗ trợ giữ lượt nguyên tử và hoàn lượt khi AI lỗi. */
class DailyUsage extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'day', 'questions'];

    public static function today(User $user): int
    {
        return (int) static::where('user_id', $user->id)->where('day', today()->toDateString())->value('questions');
    }

    /** Số lượt còn lại trong ngày; trả về null nếu không giới hạn. */
    public static function remaining(User $user): ?int
    {
        $limit = (int) Setting::get('rag.daily_limit');
        if ($limit <= 0) {
            return null;
        }

        return max(0, $limit - static::today($user));
    }

    public static function record(User $user): void
    {
        static::upsert(
            [['user_id' => $user->id, 'day' => today()->toDateString(), 'questions' => 1]],
            ['user_id', 'day'],
            ['questions' => DB::raw('questions + 1')],
        );
    }

    /** Kiểm tra và trừ 1 lượt nguyên tử trong transaction để chống gửi song song vượt giới hạn. */
    public static function tryConsume(User $user, int $limit): bool
    {
        if ($limit <= 0) {
            static::record($user);

            return true;
        }

        return DB::transaction(function () use ($user, $limit) {
            $day = today()->toDateString();
            // Tạo sẵn dòng của hôm nay: hai yêu cầu đầu ngày gửi cùng lúc không đụng khóa duy nhất
            static::insertOrIgnore(['user_id' => $user->id, 'day' => $day, 'questions' => 0]);
            $row = static::where('user_id', $user->id)->where('day', $day)->lockForUpdate()->first();
            if ((int) $row->questions >= $limit) {
                return false;
            }
            $row->increment('questions');

            return true;
        });
    }

    /** Hoàn lại 1 lượt nếu AI Service gặp sự cố và không trả về kết quả. */
    public static function refund(User $user): void
    {
        static::where('user_id', $user->id)
            ->where('day', today()->toDateString())
            ->where('questions', '>', 0)
            ->decrement('questions');
    }
}
