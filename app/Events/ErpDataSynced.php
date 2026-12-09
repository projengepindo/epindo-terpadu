<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dibroadcast saat sinkronisasi data ERP selesai, sehingga semua klien
 * terhubung melalui WebSocket menerima pembaruan data secara real-time
 * tanpa perlu menunggu polling 15 menit.
 */
class ErpDataSynced implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly array $result,
        public readonly string $period,
    ) {}

    /**
     * Event ini dipublikasikan untuk semua pengguna yang terautentikasi.
     */
    public function broadcastOn(): Channel
    {
        return new Channel('erp.sync');
    }

    /**
     * Nama event yang akan didengarkan di frontend (Laravel Echo).
     */
    public function broadcastAs(): string
    {
        return 'erp.data-synced';
    }

    /**
     * Data yang dikirim ke klien.
     */
    public function broadcastWith(): array
    {
        return [
            'period' => $this->period,
            'processed' => $this->result['processed'] ?? 0,
            'updated' => $this->result['updated'] ?? 0,
            'skipped' => $this->result['skipped'] ?? 0,
            'failed' => $this->result['failed'] ?? 0,
            'driver' => $this->result['driver'] ?? 'unknown',
            'dry_run' => $this->result['dry_run'] ?? false,
            'errors' => $this->result['errors'] ?? [],
            'synced_at' => now()->toISOString(),
        ];
    }
}
