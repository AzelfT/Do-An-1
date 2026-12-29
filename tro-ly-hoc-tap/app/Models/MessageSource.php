<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageSource extends Model
{
    public $timestamps = false;

    protected $fillable = ['message_id', 'chunk_id', 'rank', 'score'];

    public function chunk(): BelongsTo
    {
        return $this->belongsTo(Chunk::class);
    }
}
