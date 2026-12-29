<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tham số RAG dạng khóa–giá trị (FR12). */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    public const DEFAULTS = [
        'rag.top_k' => '20',
        'rag.top_n' => '5',
        'rag.history_messages' => '6',
        'rag.temperature' => '0.2',
        'rag.system_prompt' => '',
        'rag.daily_limit' => '50', // số câu hỏi tối đa mỗi sinh viên mỗi ngày, 0 = không giới hạn (NFR09)
    ];

    public static function get(string $key): string
    {
        return static::where('key', $key)->value('value') ?? (self::DEFAULTS[$key] ?? '');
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
