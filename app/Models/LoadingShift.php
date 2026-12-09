<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'line',
    'shift_code',
    'shift_date',
    'shift_time',
    'leader_name',
    'operators_list',
    'jam_kerja',
    'jumlah_mp',
    'target_hanger',
    'target_dm',
    'hasil_loading_hanger',
    'hasil_unloading_hanger',
    'hasil_loading_dm',
    'hasil_unloading_dm',
    'loading_mikron',
    'inspeksi_total_dm',
    'inspeksi_ok_dm',
    'inspeksi_ng_dm',
    'ng_pct',
    'planning_match_pct',
    'unplanned_pct',
    'catatan_loading',
    'catatan_inspeksi',
    'catatan_planning',
    'status',
])]
class LoadingShift extends Model
{
    public const MATERIAL_TYPES = ['Raw', 'Trial', 'Replatting', 'Striping', 'Striping Buffing'];

    protected function casts(): array
    {
        return [
            'shift_date' => 'date',
            'target_hanger' => 'float',
            'target_dm' => 'float',
            'hasil_loading_hanger' => 'float',
            'hasil_unloading_hanger' => 'float',
            'hasil_loading_dm' => 'float',
            'hasil_unloading_dm' => 'float',
            'loading_mikron' => 'float',
            'inspeksi_total_dm' => 'float',
            'inspeksi_ok_dm' => 'float',
            'inspeksi_ng_dm' => 'float',
            'ng_pct' => 'float',
            'planning_match_pct' => 'float',
            'unplanned_pct' => 'float',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(LoadingItem::class);
    }

    public function isUninspected(): bool
    {
        return $this->status === 'Belum Diinspeksi'
            || ($this->hasil_loading_dm > 0 && $this->inspeksi_total_dm < ($this->hasil_loading_dm * 0.92));
    }
}
