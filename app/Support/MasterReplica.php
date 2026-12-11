<?php

namespace App\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Akses ke data master `project_epindo`.
 *
 * Slave tidak lagi membaca server master secara langsung: seluruh tabel master
 * sudah direplikasi ke database lokal. Bila `DB_REPLICA_HOST` diisi, tabel
 * tersebut dibaca lewat koneksi `master_replica` (sebaiknya memakai user MySQL
 * SELECT-only). Bila tidak, dibaca lewat koneksi default. Tabel master bersifat
 * read-only di sisi slave.
 */
class MasterReplica
{
    /**
     * Tabel penanda bahwa replika master tersedia di database lokal.
     *
     * @var list<string>
     */
    private const SENTINEL_TABLES = ['mstcustomer', 'part_all', 'laporan_spv', 'karyawan_all'];

    private const REPLICA_CONNECTION = 'master_replica';

    private ?bool $available = null;

    /**
     * Koneksi untuk membaca tabel replika master.
     */
    public static function connection(): ConnectionInterface
    {
        return DB::connection(self::connectionName());
    }

    /**
     * Builder skema untuk tabel replika master.
     */
    public static function schema(): Builder
    {
        return self::connection()->getSchemaBuilder();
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
        return (string) self::connection()->getDatabaseName();
    }

    /**
     * Nama koneksi replika, atau null (koneksi default) bila replika tidak diaktifkan.
     */
    private static function connectionName(): ?string
    {
        return config('database.replica.enabled') ? self::REPLICA_CONNECTION : null;
    }

    private function detect(): bool
    {
        if ($this->available !== null) {
            return $this->available;
        }

        try {
            foreach (self::SENTINEL_TABLES as $table) {
                if (! self::schema()->hasTable($table)) {
                    return $this->available = false;
                }
            }

            return $this->available = true;
        } catch (Throwable) {
            return $this->available = false;
        }
    }
}
