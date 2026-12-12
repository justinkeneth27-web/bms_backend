<?php

namespace App\Models;

use App\Support\BarangayTable;
use App\Support\UsesBarangayTable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string $id
 * @property string|null $household_id
 * @property string $email
 * @property string $password_hash
 * @property string $head_of_family
 * @property string $barangay
 * @property string|null $contact_number
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 */
class HouseholdAccount extends Authenticatable
{
    use UsesBarangayTable;
    use HasApiTokens, Notifiable;

    protected $table = 'household_accounts';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'household_id',
        'email',
        'password_hash',
        'head_of_family',
        'barangay',
        'contact_number',
    ];

    protected $hidden = [
        'password_hash',
        'remember_token',
    ];

    /**
     * Associated household record.
     */
    public function household()
    {
        return $this->belongsTo(Household::class, 'household_id', 'id');
    }

    /**
     * Get the name of the password attribute for the user.
     */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /**
     * Get the password for the user.
     */
    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    /**
     * Verify credentials strictly against the hashed backend database password.
     */
    public function verifyPassword(string $plainPassword): bool
    {
        return Hash::check($plainPassword, $this->password_hash);
    }

    public static function findByEmailAcrossBarangays(string $email): ?self
    {
        $email = strtolower(trim($email));

        foreach (BarangayTable::BARANGAYS as $barangay) {
            $account = BarangayTable::queryFor(self::class, $barangay)
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if ($account) {
                return $account;
            }
        }

        return null;
    }
}
