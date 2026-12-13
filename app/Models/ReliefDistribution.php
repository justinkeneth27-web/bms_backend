<?php

namespace App\Models;

use App\Support\UsesBarangayTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $household_id
 * @property string|null $batch_id
 * @property string $recipient_name
 * @property string $barangay
 * @property string $purok
 * @property string $item
 * @property string $qty
 * @property string $location
 * @property \Carbon\Carbon|null $distributed_at
 * @property string $officer_name
 * @property string|null $notes
 */
class ReliefDistribution extends Model
{
    use UsesBarangayTable;

    protected $table = 'relief_distributions';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'household_id',
        'batch_id',
        'recipient_name',
        'barangay',
        'purok',
        'item',
        'qty',
        'location',
        'distributed_at',
        'officer_name',
        'notes',
    ];

    protected $casts = [
        'distributed_at' => 'datetime',
    ];

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'household_id', 'id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ReliefBatch::class, 'batch_id', 'id');
    }
}
