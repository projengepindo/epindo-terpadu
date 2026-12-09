<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'line',
    'check_date',
    'shift',
    'category',
    'process_name',
    'parameter_name',
    'std_min',
    'std_max',
    'actual_value',
    'unit',
    'status',
    'inspector_name',
    'attachment_path',
    'notes',
])]
class LineChecksheetEntry extends Model
{
    protected function casts(): array
    {
        return [
            'check_date' => 'date',
            'std_min' => 'float',
            'std_max' => 'float',
            'actual_value' => 'float',
        ];
    }
}
