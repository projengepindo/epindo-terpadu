<?php

namespace App\Enums;

enum RepairStatus: string
{
    case Draft = 'Draft';
    case WaitingExaminer = 'Menunggu Pemeriksa';
    case WaitingReceiver = 'Menunggu Penerima SPK';
    case InProgress = 'Dalam Pengerjaan';
    case Completed = 'Selesai / BAST';
    case Revision = 'Revisi';

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Completed => 'bg-emerald-100 text-emerald-800 border-emerald-300',
            self::InProgress => 'bg-blue-100 text-blue-800 border-blue-300',
            self::WaitingReceiver => 'bg-amber-100 text-amber-800 border-amber-300',
            self::WaitingExaminer => 'bg-slate-100 text-slate-800 border-slate-300',
            self::Revision => 'bg-rose-100 text-rose-800 border-rose-300',
            self::Draft => 'bg-slate-100 text-slate-600 border-slate-300',
        };
    }
}
