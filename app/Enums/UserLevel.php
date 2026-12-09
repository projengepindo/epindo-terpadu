<?php

namespace App\Enums;

enum UserLevel: int
{
    case Requester = 1;
    case Examiner = 2;
    case ReceiverSpk = 3;
    case AdminIso = 4;

    public function label(): string
    {
        return match ($this) {
            self::Requester => 'Level 1 — Pembuat / Requester',
            self::Examiner => 'Level 2 — Pemeriksa (Spv)',
            self::ReceiverSpk => 'Level 3 — Approval / Penerima SPK',
            self::AdminIso => 'Level 4 — Admin ISO',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Requester => 'Lv.1 Requester',
            self::Examiner => 'Lv.2 Pemeriksa',
            self::ReceiverSpk => 'Lv.3 Penerima SPK',
            self::AdminIso => 'Lv.4 Admin ISO',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Requester => 'bg-blue-600/30 text-blue-200 border-blue-500/40',
            self::Examiner => 'bg-amber-600/30 text-amber-200 border-amber-500/40',
            self::ReceiverSpk => 'bg-emerald-600/30 text-emerald-200 border-emerald-500/40',
            self::AdminIso => 'bg-purple-600/30 text-purple-200 border-purple-500/40',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Requester => 'Hak Akses Requester: Input SPP baru, TTD Diminta, Approval Reschedule & BAST Diterima.',
            self::Examiner => 'Hak Akses Pemeriksa: Verifikasi permohonan, isi Penyebab, TTD Diperiksa atau kembalikan Revisi.',
            self::ReceiverSpk => 'Hak Akses Penerima SPK (GA/Maint): Terima SPK, atur Kesanggupan Tgl Perbaikan, update Progress, ajukan Reschedule & BAST Dibuat.',
            self::AdminIso => 'Hak Akses Admin ISO: Kontrol penuh seluruh modul, override approval, audit trail & manajemen user.',
        };
    }
}
