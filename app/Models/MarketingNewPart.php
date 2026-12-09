<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MarketingNewPart extends Model
{
    protected $fillable = [
        'code', 'customer_code', 'customer_name', 'part_name', 'part_no',
        'spesifikasi', 'warna', 'mikron', 'luas_dm2', 'standar_line',
        'drawing_ref', 'tgl_terima_gambar', 'harga_hitung', 'no_penawaran',
        'tgl_penawaran', 'hasil_trial_engineering', 'tgl_trial', 'catatan_engineering',
        'approval_customer', 'harga_approved', 'tgl_approval_customer', 'stage',
        'promoted_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tgl_terima_gambar' => 'date',
            'tgl_penawaran' => 'date',
            'tgl_trial' => 'date',
            'tgl_approval_customer' => 'date',
            'promoted_at' => 'datetime',
            'mikron' => 'float',
            'luas_dm2' => 'float',
            'harga_hitung' => 'float',
            'harga_approved' => 'float',
        ];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(MarketingNewPartLog::class, 'marketing_new_part_id');
    }

    public function regularPart(): HasOne
    {
        return $this->hasOne(MarketingRegularPart::class, 'marketing_new_part_id');
    }
}
