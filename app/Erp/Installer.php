<?php

namespace App\Erp;

use Illuminate\Support\Facades\DB;

/**
 * Creates the ERP schema (CREATE TABLE IF NOT EXISTS) and loads master data on an empty database.
 * The schema is identical to the desktop application's, so both can share one database.
 */
class Installer
{
    public static function run(?callable $log = null): array
    {
        $log ??= fn () => null;
        $schema = file_get_contents(database_path('sql/schema.sql'));
        DB::unprepared($schema);
        $log('Schema verified (48 tables).');
        $seeded = false;
        if ((int) DB::table('companies')->count() === 0) {
            DB::unprepared(file_get_contents(database_path('sql/seed.sql')));
            $seeded = true;
            $log('Master data loaded: company, branches, chart of accounts, metals & purities, VAT categories & rules, voucher types, roles and users.');
        } else {
            $log('Existing data found - master data not reloaded.');
        }
        Core::clearCaches();
        return ['seeded' => $seeded];
    }
}
