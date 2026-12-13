<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EngAiQuery extends Model
{
    protected $fillable = [
        'session_id', 'user_id', 'question', 'answer', 'retrieved_context', 'metadata',
        'intent', 'confidence', 'tokens_prompt', 'tokens_completion', 'latency_ms',
        'model_used', 'answered_at',
    ];

    protected function casts(): array
    {
        return [
            'retrieved_context' => 'array',
            'metadata' => 'array',
            'confidence' => 'float',
            'answered_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(EngAiSession::class, 'session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(EngAiFeedback::class, 'query_id');
    }
}
