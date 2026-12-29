<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Message extends Model
{
    const UPDATED_AT = null;

    protected $fillable = [
        'conversation_id', 'parent_id', 'role', 'content', 'rewritten_query', 'answered', 'latency_ms', 'tokens_used',
    ];

    protected $casts = ['answered' => 'boolean'];

    public function parent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Message::class, 'parent_id');
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(Bookmark::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(MessageSource::class)->orderBy('rank');
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class);
    }
}
