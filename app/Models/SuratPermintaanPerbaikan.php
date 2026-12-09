<?php

namespace App\Models;

class SuratPermintaanPerbaikan extends RepairOrder
{
    protected $table = 'repair_orders';

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
    }
}
