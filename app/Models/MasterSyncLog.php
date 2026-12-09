<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'source',
    'year',
    'status',
    'message',
    'details',
    'synced_by',
    'synced_at',
])]
class MasterSyncLog extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'synced_by');
    }
}
