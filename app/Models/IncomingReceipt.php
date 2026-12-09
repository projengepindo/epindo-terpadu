<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IncomingReceipt extends Model
{
    protected $fillable = [
        'incoming_number', 'no_sj_customer', 'tgl_sj_customer', 'tgl_input',
        'input_delay_workdays', 'is_late_input', 'no_po_customer', 'customer',
        'nama_part', 'satuan', 'qty_sj', 'qty_aktual', 'verified_part_match',
        'verifikasi_catatan', 'standar_line', 'perlu_buffing', 'status',
        'subcon_name', 'no_sj_subcon_out', 'tgl_kirim_subcon', 'no_sj_subcon_in',
        'tgl_kembali_subcon', 'buffing_cycle', 'qty_in_buffing', 'qty_ok_total',
        'qty_ng_material_total', 'pic_incoming', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tgl_sj_customer' => 'date',
            'tgl_input' => 'date',
            'tgl_kirim_subcon' => 'date',
            'tgl_kembali_subcon' => 'date',
            'is_late_input' => 'boolean',
            'verified_part_match' => 'boolean',
            'perlu_buffing' => 'boolean',
            'qty_sj' => 'float',
            'qty_aktual' => 'float',
            'qty_in_buffing' => 'float',
            'qty_ok_total' => 'float',
            'qty_ng_material_total' => 'float',
        ];
    }

    public function checkCards(): HasMany
    {
        return $this->hasMany(IncomingCheckCard::class, 'incoming_receipt_id');
    }

    public function buffingLogs(): HasMany
    {
        return $this->hasMany(IncomingBuffingLog::class, 'incoming_receipt_id');
    }
}
