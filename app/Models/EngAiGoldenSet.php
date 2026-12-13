<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'question',
    'category',
    'expected_line',
    'expected_source_type',
    'expected_period',
    'expected_source_ids',
    'expected_keywords',
    'expected_answer',
    'difficulty',
    'is_active',
])]
class EngAiGoldenSet extends Model
{
    protected $table = 'eng_ai_golden_sets';

    protected $casts = [
        'expected_source_ids' => 'array',
        'expected_keywords' => 'array',
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeLine($query, ?string $line)
    {
        if ($line === null) {
            return $query;
        }

        return $query->where(function ($q) use ($line) {
            $q->where('expected_line', $line)
                ->orWhereNull('expected_line');
        });
    }
}
