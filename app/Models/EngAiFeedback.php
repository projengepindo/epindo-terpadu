<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EngAiFeedback extends Model
{
    protected $fillable = ['query_id', 'user_id', 'rating', 'comment'];

    public function aiQuery(): BelongsTo
    {
        return $this->belongsTo(EngAiQuery::class, 'query_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
