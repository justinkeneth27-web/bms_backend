<?php

namespace App\Models;

class NagsipitHouseholdAccount extends HouseholdAccount
{
    protected $table = 'nagsipit_household_accounts';

    public function initializeUsesBarangayTable(): void
    {
    }
}
