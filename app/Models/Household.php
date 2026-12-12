<?php

namespace App\Models;

use App\Support\UsesBarangayTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $head_of_family
 * @property \Carbon\Carbon|string|null $birthday
 * @property int $age
 * @property string $contact_number
 * @property int $number_of_members
 * @property string|null $house_number
 * @property string $purok
 * @property string $barangay
 * @property string $complete_address
 * @property array<string, float>|null $location
 * @property string $status
 * @property string|null $status_note
 * @property int $resident_status_attempts
 * @property bool $resident_evacuation_choice_used
 * @property string $evacuation_verification_status
 * @property string|null $evacuation_center_id
 * @property string $verification_status
 * @property array<int, string>|null $special_needs
 * @property array<int, array<string, mixed>>|null $family_members
 * @property \Carbon\Carbon|null $last_status_update
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 */
class Household extends Model
{
    use UsesBarangayTable;

    protected $table = 'households';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'head_of_family',
        'birthday',
        'age',
        'contact_number',
        'number_of_members',
        'house_number',
        'purok',
        'barangay',
        'complete_address',
        'location',
        'status',
        'status_note',
        'resident_status_attempts',
        'resident_evacuation_choice_used',
        'evacuation_verification_status',
        'evacuation_center_id',
        'verification_status',
        'special_needs',
        'family_members',
        'last_status_update',
    ];

    protected $casts = [
        'location' => 'array',
        'special_needs' => 'array',
        'family_members' => 'array',
        'birthday' => 'date',
        'age' => 'integer',
        'number_of_members' => 'integer',
        'resident_status_attempts' => 'integer',
        'resident_evacuation_choice_used' => 'boolean',
        'last_status_update' => 'datetime',
    ];

    public function evacuationCenter(): BelongsTo
    {
        return $this->belongsTo(EvacuationCenter::class, 'evacuation_center_id', 'id');
    }

    public function reliefDistributions(): HasMany
    {
        return $this->hasMany(ReliefDistribution::class, 'household_id', 'id');
    }

    /**
     * Scope query to specific barangay.
     */
    public function scopeForBarangay(Builder $query, string $barangay): Builder
    {
        return $query->where('barangay', $barangay);
    }

    /**
     * Scope query by alert status (SAFE, MODERATE, EMERGENCY).
     */
    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', strtoupper($status));
    }
}
