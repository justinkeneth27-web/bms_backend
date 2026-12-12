<?php

namespace App\Models;

use App\Support\UsesBarangayTable;
use Illuminate\Database\Eloquent\Model;

class BarangayConfig extends Model
{
    use UsesBarangayTable;

    protected $table = 'barangay_configs';

    protected $fillable = [
        'name',
        'center_lat',
        'center_lng',
        'puroks',
        'hotline',
        'evacuation_lead',
        'alternate_hotline',
        'emergency_radio_channel',
        'resident_center_change_unlocked',
    ];

    protected $casts = [
        'puroks' => 'array',
        'center_lat' => 'float',
        'center_lng' => 'float',
        'resident_center_change_unlocked' => 'boolean',
    ];
}
