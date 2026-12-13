<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EngAiSession extends Model
{
    protected $fillable = ['user_id', 'title', 'context', 'status', 'last_activity_at'];

    protected function casts(): array
    {
        return ['context' => 'array', 'last_activity_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function queries(): HasMany
    {
        return $this->hasMany(EngAiQuery::class, 'session_id');
    }
}
