<?php

namespace App\Services;

use App\Support\MasterReplica;
use Throwable;

/**
 * Omzet bulanan dari tabel `invoice` ERP (replika master, read-only).
 */
class InvoiceRevenueService
{
    /**
     * Total DPP invoice pada satu bulan. Null bila replika tidak tersedia,
     * agar pemanggil bisa membedakan "belum ada invoice" dan "data tidak terbaca".
     */
    public function dppForMonth(int $year, int $month): ?float
    {
        if (! MasterReplica::isAvailable()) {
            return null;
        }

        try {
            $total = MasterReplica::connection()->table('invoice')
                ->whereNull('deleted_at')
                ->where('dpp', '>', 0)
                ->whereYear('tgl_invoice', $year)
                ->whereMonth('tgl_invoice', $month)
                ->sum('dpp');
        } catch (Throwable) {
            return null;
        }

        return (float) $total;
    }
}
