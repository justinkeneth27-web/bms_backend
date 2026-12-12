<?php

namespace App\Models;

class BuangHouseholdAccount extends HouseholdAccount
{
    protected $table = 'buang_household_accounts';

    public function initializeUsesBarangayTable(): void
    {
    }
}
