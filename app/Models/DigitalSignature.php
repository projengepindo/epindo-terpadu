<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DigitalSignature extends Model
{
    protected $fillable = [
        'document_type',
        'document_id',
        'document_label',
        'slot_key',
        'slot_label',
        'user_id',
        'signer_name',
        'signer_title',
        'signature_image',
        'signature_hash',
        'ip_address',
        'user_agent',
        'notes',
        'signed_at',
        'revoked_at',
    ];

    protected $casts = [
        'signed_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive($query)
    {
        return $query->whereNull('revoked_at');
    }

    public function scopeForDocument($query, string $type, string $id)
    {
        return $query->where('document_type', $type)->where('document_id', $id);
    }

    public function shortHash(): string
    {
        return strtoupper(substr($this->signature_hash, 0, 10));
    }

    public function isValid(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        return hash_equals($this->signature_hash, self::computeHash(
            $this->document_type,
            $this->document_id,
            $this->slot_key,
            (int) $this->user_id,
            $this->signer_name,
            $this->signed_at->toIso8601String()
        ));
    }

    public static function computeHash(
        string $docType,
        string $docId,
        string $slotKey,
        int $userId,
        string $signerName,
        string $isoTimestamp
    ): string {
        $payload = implode('|', [$docType, $docId, $slotKey, $userId, $signerName, $isoTimestamp]);

        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }
}
