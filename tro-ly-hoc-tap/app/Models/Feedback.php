<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Feedback extends Model
{
    const UPDATED_AT = null;

    protected $table = 'feedbacks';

    protected $fillable = ['message_id', 'user_id', 'rating', 'comment'];
}
