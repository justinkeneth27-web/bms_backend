<?php

namespace App\Support;

trait UsesBarangayTable
{
    public function initializeUsesBarangayTable(): void
    {
        $barangay = config('barangay.current');
        if ($barangay) {
            $this->setTable(BarangayTable::tableName($this->getTable(), $barangay));
        }
    }
}
