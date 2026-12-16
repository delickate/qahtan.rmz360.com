<?php

namespace Database\Seeders;

use App\Erp\Core;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads the company's real opening position taken from Suntech: branches, currencies, chart of accounts,
 * customers and suppliers, stock codes and the posted opening balance / stock / metal documents.
 *
 * The data file (database/seeders/data/suntech_opening.sql.gz) is exported from a database where
 * `php artisan qj:import-suntech` has been run and reconciled, so the server does not need the Suntech database.
 * It REPLACES the documents, stock, customers, suppliers and accounts on the target database.
 *
 * php artisan db:seed --class=SuntechDataSeeder --force
 */
class SuntechDataSeeder extends Seeder
{
    private const DATA_FILE = 'seeders/data/suntech_opening.sql.gz';

    /** Tables replaced by the data file. */
    private const REPLACED = ['branches', 'locations', 'currencies', 'accounts', 'divisions', 'parties', 'products', 'product_attachments', 'vouchers',
        'voucher_lines', 'voucher_payments', 'allocations', 'gl_entries', 'stock_movements', 'metal_movements', 'doc_series', 'fixings', 'pdcs', 'tax_overrides'];

    /** Tables that only hold documents made from the replaced data, so they are emptied too. */
    private const CLEARED = ['dismantle_items', 'dismantles', 'einvoice_log', 'job_card_items', 'job_cards', 'stock_verification_items', 'stock_verifications'];

    public function run(): void
    {
        $file = database_path(self::DATA_FILE);
        if (! is_file($file)) {
            throw new RuntimeException('Data file not found: '.$file);
        }
        $ownDocuments = DB::table('vouchers')->where(function ($q) {
            $q->whereNull('extra')->orWhereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(extra, '$.source')), '') <> 'suntech'");
        })->where('voucher_type', '<>', 'FYC')->count();
        if ($ownDocuments > 0 && ! env('SUNTECH_SEED_OVERWRITE')) {
            throw new RuntimeException("This database already has $ownDocuments documents that did not come from Suntech. "
                .'They would be deleted. If they are only test data, run again with SUNTECH_SEED_OVERWRITE=1.');
        }

        $sql = gzdecode((string) file_get_contents($file));
        if ($sql === false || ! str_contains($sql, 'INSERT INTO `accounts`')) {
            throw new RuntimeException('The data file is damaged.');
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            DB::transaction(function () use ($sql) {
                foreach ([...self::CLEARED, ...self::REPLACED] as $table) {
                    DB::table($table)->delete();
                }
                foreach ($this->statements($sql) as $statement) {
                    DB::unprepared($statement);
                }
            });
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
        Core::clearCaches();

        $this->command?->info(sprintf('Loaded %d branches, %d accounts, %d customers and suppliers, %d stock codes and %d opening documents.',
            DB::table('branches')->count(), DB::table('accounts')->count(), DB::table('parties')->count(), DB::table('products')->count(), DB::table('vouchers')->count()));
        $this->command?->warn('Give users access to the new branches (HK, JEWHK) in Utilities > Users.');
    }

    /**
     * Splits the dump into its INSERT statements (one per line in mysqldump's compact output).
     *
     * @return list<string>
     */
    private function statements(string $sql): array
    {
        return array_values(array_filter(preg_split('/;\r?\n(?=INSERT INTO )/', rtrim(trim($sql), ';')) ?: [], fn ($s) => str_starts_with(ltrim($s), 'INSERT INTO ')));
    }
}
