<?php

namespace App\Services;

use App\Models\DigitalSignature;
use App\Models\User;
use Illuminate\Support\Collection;

class DigitalSignatureService
{
    public const MODULE_LABELS = [
        'opac' => 'Laporan OPAC',
        'kpi_target' => 'Target KPI Tahunan',
        'kpi_approval' => 'Persetujuan KPI',
        'repair_order' => 'Surat Permintaan Perbaikan (SPP)',
        'checksheet' => 'Check Sheet Line',
        'surat_jalan' => 'Surat Jalan',
        'cbd' => 'CBD Calculator',
        'meeting_audit' => 'Minute of Meeting & Audit',
        'input_data' => 'Input Data Sistem',
    ];

    public function __construct(
        private readonly AuditTrailService $audit,
    ) {}

    public function forDocument(string $docType, string $docId): Collection
    {
        return DigitalSignature::active()
            ->forDocument($docType, $docId)
            ->orderByDesc('signed_at')
            ->get()
            ->unique('slot_key')
            ->keyBy('slot_key');
    }

    public function sign(
        User $user,
        string $docType,
        string $docId,
        string $docLabel,
        string $slotKey,
        string $slotLabel,
        ?string $signatureImage = null,
        ?string $notes = null,
        ?string $ip = null,
        ?string $ua = null,
        bool $saveAsDefault = false
    ): DigitalSignature {
        // Cabut TTD aktif sebelumnya pada slot yang sama agar riwayat tetap terjaga
        DigitalSignature::active()
            ->forDocument($docType, $docId)
            ->where('slot_key', $slotKey)
            ->update(['revoked_at' => now()]);

        $img = $signatureImage ?: $user->default_signature_image;
        if ($saveAsDefault && $signatureImage) {
            $user->forceFill(['default_signature_image' => $signatureImage])->save();
        }

        $signedAt = now();
        $title = $user->job_title ?: ($user->role?->label() ?? 'User');
        $hash = DigitalSignature::computeHash(
            $docType,
            $docId,
            $slotKey,
            (int) $user->id,
            $user->name,
            $signedAt->toIso8601String()
        );

        $sig = DigitalSignature::create([
            'document_type' => $docType,
            'document_id' => $docId,
            'document_label' => $docLabel,
            'slot_key' => $slotKey,
            'slot_label' => $slotLabel,
            'user_id' => $user->id,
            'signer_name' => $user->name,
            'signer_title' => $title,
            'signature_image' => $img,
            'signature_hash' => $hash,
            'ip_address' => $ip,
            'user_agent' => $ua ? mb_substr($ua, 0, 250) : null,
            'notes' => $notes,
            'signed_at' => $signedAt,
        ]);

        $this->audit->record("Tanda tangan digital [{$slotLabel}] pada {$docLabel} (Hash: {$sig->shortHash()})");

        return $sig;
    }

    public function verify(string $hash): ?DigitalSignature
    {
        $clean = strtolower(trim($hash));
        if ($clean === '') {
            return null;
        }

        return DigitalSignature::with('user')
            ->where('signature_hash', $clean)
            ->orWhere('signature_hash', 'like', $clean.'%')
            ->first();
    }

    public function revoke(DigitalSignature $sig, User $actor): void
    {
        $sig->update(['revoked_at' => now()]);
        $this->audit->record("Mencabut tanda tangan digital [{$sig->slot_label}] pada {$sig->document_label} oleh {$actor->name}");
    }
}
