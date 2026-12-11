<?php

namespace App\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Akses ke data master `project_epindo`.
 *
 * Slave tidak lagi membaca server master secara langsung: seluruh tabel master
 * sudah direplikasi ke database lokal, sehingga dibaca lewat koneksi default.
 * Tabel master bersifat read-only di sisi slave.
 */
class MasterReplica
{
    /**
     * Tabel penanda bahwa replika master tersedia di database lokal.
     *
     * @var list<string>
     */
    private const SENTINEL_TABLES = ['mstcustomer', 'part_all', 'laporan_spv', 'karyawan_all'];

    private ?bool $available = null;

    /**
     * Koneksi untuk membaca tabel replika master (koneksi default).
     */
    public static function connection(): ConnectionInterface
    {
        return DB::connection();
    }

    /**
     * Apakah tabel replika master tersedia di database lokal.
     */
    public static function isAvailable(): bool
    {
        return app(self::class)->detect();
    }

    /**
     * Nama database lokal yang memuat replika master.
     */
    public static function databaseName(): string
    {
        return (string) DB::connection()->getDatabaseName();
    }

    private function detect(): bool
    {
        if ($this->available !== null) {
            return $this->available;
        }

        try {
            foreach (self::SENTINEL_TABLES as $table) {
                if (! Schema::hasTable($table)) {
                    return $this->available = false;
                }
            }

            return $this->available = true;
        } catch (Throwable) {
            return $this->available = false;
        }
    }
}
