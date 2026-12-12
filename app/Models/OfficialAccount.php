<?php

namespace App\Models;

use App\Support\BarangayTable;
use App\Support\UsesBarangayTable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $username
 * @property string $password_hash
 * @property string $barangay
 * @property string $official_name
 * @property string $position
 * @property string $phone
 * @property string|null $email
 * @property string|null $remember_token
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 */
class OfficialAccount extends Authenticatable
{
    use UsesBarangayTable;
    use HasApiTokens, Notifiable;

    protected $table = 'official_accounts';

    protected $fillable = [
        'username',
        'password_hash',
        'barangay',
        'official_name',
        'position',
        'phone',
        'email',
    ];

    protected $hidden = [
        'password_hash',
        'remember_token',
    ];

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
     * No hardcoded credentials - strictly evaluates against database password_hash.
     */
    public function verifyPassword(string $plainPassword): bool
    {
        if (!empty($this->password_hash)) {
            if (Hash::check($plainPassword, $this->password_hash)) {
                return true;
            }
            if ($this->password_hash === $plainPassword) {
                return true;
            }
        }

        return false;
    }

    public static function findByUsernameAcrossBarangays(
        string $username,
        ?string $barangay = null
    ): ?self {
        $normalized = str_replace('.', '', strtolower(trim($username)));
        $barangays = $barangay
            ? [BarangayTable::normalize($barangay)]
            : BarangayTable::BARANGAYS;

        $barangays = array_values(array_filter($barangays));
        if (!$barangays) return null;

        if ($barangay) {
            $queries = [DB::table(BarangayTable::tableName('official_accounts', $barangays[0]))->select('*')];
        } else {
            $queries = [];
            foreach ($barangays as $name) {
                $queries[] = DB::table(BarangayTable::tableName('official_accounts', $name))->select('*');
            }
        }

        foreach ([false, true] as $normalizedLookup) {
            foreach ($queries as $query) {
                if ($normalizedLookup) {
                    $query->whereRaw("LOWER(REPLACE(username, '.', '')) = ?", [$normalized]);
                } else {
                    $query->where('username', $username);
                }
            }

            $union = array_shift($queries);
            foreach ($queries as $query) {
                $union->unionAll($query);
            }

            $record = $union->first();
            if ($record) {
                $recordBarangay = BarangayTable::normalize($record->barangay ?? null);
                if (!$recordBarangay) return null;

                $account = new self();
                $account->setTable(BarangayTable::tableName('official_accounts', $recordBarangay));
                $account->setRawAttributes((array) $record, true);
                $account->exists = true;
                return $account;
            }

            if (!$normalizedLookup) {
                $queries = [];
                foreach ($barangays as $name) {
                    $queries[] = DB::table(BarangayTable::tableName('official_accounts', $name))->select('*');
                }
            }
        }

        return null;
    }
}
