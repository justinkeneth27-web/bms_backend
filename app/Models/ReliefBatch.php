<?php

namespace App\Models;

use App\Support\UsesBarangayTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $barangay
 * @property string $name
 */
class ReliefBatch extends Model
{
    use UsesBarangayTable;

    protected $table = 'relief_batches';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'barangay',
        'name',
    ];

    public function distributions(): HasMany
    {
        return $this->hasMany(ReliefDistribution::class, 'batch_id', 'id');
    }
}
