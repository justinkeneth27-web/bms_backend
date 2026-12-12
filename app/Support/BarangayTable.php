<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BarangayTable
{
    public const BARANGAYS = ['Buang', 'Nagsipit'];

    public static function normalize(?string $barangay): ?string
    {
        if ($barangay === null) {
            return null;
        }

        foreach (self::BARANGAYS as $known) {
            if (strcasecmp(trim($barangay), $known) === 0) {
                return $known;
            }
        }

        return null;
    }

    public static function tableName(string $baseTable, ?string $barangay): string
    {
        $barangay = self::normalize($barangay);
        if ($barangay === null) {
            return $baseTable;
        }

        $suffix = strtolower($barangay);
        if (str_ends_with($baseTable, "_{$suffix}") || str_starts_with($baseTable, "{$suffix}_")) {
            return $baseTable;
        }

        return "{$suffix}_{$baseTable}";
    }

    public static function queryFor(string $modelClass, string $barangay): Builder
    {
        /** @var Model $model */
        $model = new $modelClass();
        $model->setTable(self::tableName($model->getTable(), $barangay));

        return $model->newQuery();
    }
}
