<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Tham số RAG dạng khóa–giá trị (FR12), có cache để tránh truy vấn lặp mỗi lượt chat. */
class Setting extends Model
{
    private const CACHE_KEY = 'app.rag_settings';

    protected $fillable = ['key', 'value'];

    public const DEFAULTS = [
        'rag.top_k' => '20',
        'rag.top_n' => '5',
        'rag.history_messages' => '6',
        'rag.temperature' => '0.2',
        'rag.system_prompt' => '',
        'rag.daily_limit' => '50', // số câu hỏi tối đa mỗi sinh viên mỗi ngày, 0 = không giới hạn (NFR09)
    ];

    protected static function booted(): void
    {
        static::saved(fn () => static::flushCache());
        static::deleted(fn () => static::flushCache());
    }

    public static function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Đọc toàn bộ cấu hình trong một truy vấn duy nhất. */
    public static function allCached(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => static::pluck('value', 'key')->all());
        } catch (\Throwable) {
            return []; // CSDL lỗi thì tạm dùng mặc định, không ghi kết quả rỗng vào cache
        }
    }

    public static function get(string $key): string
    {
        $all = static::allCached();

        return array_key_exists($key, $all) ? (string) $all[$key] : (self::DEFAULTS[$key] ?? '');
    }

    /** Các tham số gửi kèm mỗi yêu cầu tới AI Service. */
    public static function ragOptions(): array
    {
        return [
            'top_k' => (int) static::get('rag.top_k'),
            'top_n' => (int) static::get('rag.top_n'),
            'temperature' => (float) static::get('rag.temperature'),
            'system_prompt' => static::get('rag.system_prompt'),
        ];
    }
}
