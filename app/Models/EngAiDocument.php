<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EngAiDocument extends Model
{
    protected $fillable = [
        'source_type', 'source_path', 'title', 'content', 'metadata',
        'language', 'credibility', 'indexed_at',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'credibility' => 'float', 'indexed_at' => 'datetime'];
    }
}
