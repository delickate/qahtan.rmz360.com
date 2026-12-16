<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Applies the owner's answers to the "Jewellery ERP questionnaire" (12/12/26).
 * Schema additions are guarded with hasColumn() and every data change is idempotent, so the
 * migration is safe on the shared desktop database and on a fresh install (it runs after the seed).
 * Question numbers (Q..) refer to the questionnaire.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const SETTINGS = [
        'negative_stock' => 'block',              // Q10: blocked unless authorised
        'walkin_sale_limit' => '5000',            // Q50: open a customer account above AED 5,000
        'aml_cash_threshold' => '55000',          // Q100: AED 55,000 linked cash per calendar year
        'kyc_policy' => 'approve',                // Q104: warn and allow with a manager's approval
        'kyc_retention_years' => '6',             // Q105
        'discount_on_making_only' => '1',         // Q37
        'charge_allocation' => 'pcs',             // Q16: extra costs shared per piece
        'backdate_requires_approval' => '1',      // Q119
        'bank_change_approval' => '1',            // Q53
        'dismantle_new_code_after_days' => '365', // Q66
        'dismantle_metal_valuation' => 'current_rate', // Q67
    ];

    /** Q9: exact gold purity bands (per-mille, 1 decimal). @var array<string, array{0: float, 1: float, 2: string}> */
    private const GOLD_BANDS = [
        '24K999' => [991.0, 999.9, '24K (991 - 999.9)'],
        '22K' => [881.0, 990.9, '22K (881 - 990)'],
        '21K' => [841.0, 880.9, '21K (841 - 880)'],
        '20K' => [761.0, 840.9, '20K (761 - 840)'],
        '18K' => [725.0, 760.9, '18K (725 - 760)'],
        '14K' => [585.0, 724.9, '14K (585 - 724)'],
        'B14K' => [0.1, 584.9, 'Below 14K (001 - 584)'],
        'SCRAP' => [0.1, 999.9, 'Scrap Gold (001 - 999.9)'],
    ];

    /** Q22 / Q23: locations inside every branch. @var array<string, array{0: string, 1: string}> */
    private const LOCATIONS = [
        'SHOW' => ['Showcase', 'store'],
        'CNTR' => ['Counter', 'store'],
        'SAFE' => ['Safe', 'store'],
        'TRAY' => ['Tray', 'store'],
        'OUT' => ['Out for repair / polishing / certification', 'external'],
    ];

    /** Q115 / Q119 / Q127: who may see cost and approve. @var array<string, list<string>> */
    private const GRANTS = [
        'Administrator' => ['sales.below_cost', 'cost.view', 'reports.profit', 'vouchers.backdate', 'inventory.negative', 'parties.approve_bank', 'kyc.override', 'tax.override', 'approve.vouchers'],
        'Accountant' => ['cost.view', 'reports.profit', 'vouchers.backdate', 'inventory.negative', 'parties.approve_bank', 'kyc.override'],
        'Branch Manager' => ['sales.below_cost', 'cost.view', 'vouchers.backdate', 'inventory.negative', 'kyc.override', 'tax.override', 'approve.vouchers', 'sales.cancel', 'metal.cancel', 'accounting.cancel', 'purchases.cancel'],
        'Inventory Manager' => ['cost.view'],
        'Manufacturing Manager' => ['cost.view'],
        'Auditor' => ['cost.view', 'reports.profit'],
    ];

    public function up(): void
    {
        $this->addColumns();
        if (! DB::table('companies')->exists()) {
            return;
        }
        $this->applySettings();
        $this->applyPurities();
        $this->applyTaxRules();
        $this->addPearlsDivision();
        $this->addLocations();
        $this->applyGrants();
    }

    public function down(): void
    {
        // Intentionally not reversible: these are business settings of the live company database.
    }

    private function addColumns(): void
    {
        $add = function (string $table, string $column, callable $definition): void {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $definition($t));
            }
        };

        $add('branches', 'emirate', fn (Blueprint $t) => $t->string('emirate', 40)->nullable()->after('country'));

        $add('locations', 'kind', fn (Blueprint $t) => $t->string('kind', 20)->nullable()->default('store')->after('name'));
        $add('locations', 'responsible_user_id', fn (Blueprint $t) => $t->integer('responsible_user_id')->nullable()->after('kind'));

        $add('products', 'expected_return_date', fn (Blueprint $t) => $t->date('expected_return_date')->nullable()->after('location_id'));

        $add('parties', 'ring_size', fn (Blueprint $t) => $t->string('ring_size', 20)->nullable());
        $add('parties', 'birthday', fn (Blueprint $t) => $t->date('birthday')->nullable());
        $add('parties', 'anniversary', fn (Blueprint $t) => $t->date('anniversary')->nullable());
        $add('parties', 'marketing_consent', fn (Blueprint $t) => $t->boolean('marketing_consent')->nullable()->default(false));
        $add('parties', 'id_expiry', fn (Blueprint $t) => $t->date('id_expiry')->nullable());
        $add('parties', 'id_copy_path', fn (Blueprint $t) => $t->string('id_copy_path', 500)->nullable());
        $add('parties', 'risk_rating', fn (Blueprint $t) => $t->string('risk_rating', 10)->nullable()->default('low'));
        $add('parties', 'bank_name', fn (Blueprint $t) => $t->string('bank_name', 80)->nullable());
        $add('parties', 'bank_account_no', fn (Blueprint $t) => $t->string('bank_account_no', 40)->nullable());
        $add('parties', 'bank_iban', fn (Blueprint $t) => $t->string('bank_iban', 40)->nullable());
        $add('parties', 'bank_swift', fn (Blueprint $t) => $t->string('bank_swift', 20)->nullable());
        $add('parties', 'bank_pending', fn (Blueprint $t) => $t->json('bank_pending')->nullable());

        $add('payment_methods', 'commission_pct', fn (Blueprint $t) => $t->decimal('commission_pct', 6, 3)->nullable()->default(0));
        $add('voucher_payments', 'commission', fn (Blueprint $t) => $t->decimal('commission', 18, 2)->nullable()->default(0));

        $add('users', 'approval_pin_hash', fn (Blueprint $t) => $t->string('approval_pin_hash', 100)->nullable());
    }

    private function applySettings(): void
    {
        foreach (self::SETTINGS as $key => $value) {
            DB::table('settings')->updateOrInsert(['k' => $key], ['v' => $value]);
        }
    }

    private function applyPurities(): void
    {
        $gold = DB::table('metal_types')->where('code', 'GOLD')->value('id');
        if (! $gold) {
            return;
        }
        foreach (self::GOLD_BANDS as $code => [$min, $max, $name]) {
            DB::table('metal_purities')->where(['metal_type_id' => $gold, 'code' => $code])->update(['min_purity' => $min, 'max_purity' => $max, 'name' => $name, 'is_active' => 1]);
        }
        // 24K is one band (991 - 999.9) - the separate 995 grade overlaps it.
        DB::table('metal_purities')->where(['metal_type_id' => $gold, 'code' => '24K995'])->update(['is_active' => 0]);
    }

    /** Q89: bullion and coins of 99% purity or more are zero-rated (not exempt). */
    private function applyTaxRules(): void
    {
        DB::table('tax_rules')->where('tax_code', 'EX')->where('metal_forms', 'bullion,coin,rough')->where('purity_min', 995)
            ->update(['tax_code' => 'ZR', 'purity_min' => 990]);
        DB::table('tax_rules')->where('tax_code', 'ZR')->where('metal_forms', 'bullion,coin,rough')
            ->update(['name' => DB::raw("REPLACE(REPLACE(name, '>=995', '>=990'), '- exempt', '- zero rated')")]);
        DB::table('tax_rules')->where('tax_code', 'RCM')->where('line_kind', 'metal')->where('purity_max', 994.9)
            ->update(['purity_max' => 989.9, 'name' => DB::raw("REPLACE(name, 'below 995', 'below 990')")]);
    }

    /** Q12: a separate division for pearls, with its own inventory, sales and cost of sales accounts. */
    private function addPearlsDivision(): void
    {
        foreach (['Akoya', 'Freshwater', 'Keshi', 'Natural (Gulf / Basra)', 'South Sea', 'Tahitian'] as $i => $pearlType) {
            DB::table('lookups')->updateOrInsert(['type' => 'pearl_type', 'value' => $pearlType], ['sort_order' => $i, 'is_active' => 1]);
        }
        if (DB::table('divisions')->where('code', 'P')->exists()) {
            return;
        }
        $account = function (string $code, string $name, string $type, string $key, string $siblingKey): ?int {
            $existing = DB::table('accounts')->where('system_key', $key)->value('id');
            if ($existing) {
                return (int) $existing;
            }
            $sibling = DB::table('accounts')->where('system_key', $siblingKey)->first();
            if (! $sibling || DB::table('accounts')->where('code', $code)->exists()) {
                return null;
            }

            return (int) DB::table('accounts')->insertGetId(['code' => $code, 'name' => $name, 'type' => $type, 'parent_id' => $sibling->parent_id,
                'is_group' => 0, 'sub_type' => $sibling->sub_type, 'system_key' => $key, 'currency' => 'AED', 'is_active' => 1]);
        };
        DB::table('divisions')->insert([
            'code' => 'P', 'name' => 'Pearls', 'has_codes' => 1, 'has_picture' => 1,
            'inventory_account_id' => $account('1163', 'Inventory - Pearls (P)', 'asset', 'INV_P', 'INV_C'),
            'sales_account_id' => $account('4112', 'Sales - Pearls', 'income', 'SALES_P', 'SALES_C'),
            'cogs_account_id' => $account('5114', 'Cost of Sales - Pearls', 'expense', 'COGS_P', 'COGS_C'),
            'cost_centre_id' => DB::table('cost_centres')->where('code', 'PR')->value('id'),
            'sort_order' => 4,
        ]);
    }

    private function addLocations(): void
    {
        foreach (DB::table('branches')->pluck('id') as $branchId) {
            foreach (self::LOCATIONS as $code => [$name, $kind]) {
                DB::table('locations')->updateOrInsert(['branch_id' => $branchId, 'code' => $code], ['name' => $name, 'kind' => $kind, 'is_active' => 1]);
            }
        }
    }

    private function applyGrants(): void
    {
        foreach (self::GRANTS as $roleName => $perms) {
            $roleId = DB::table('roles')->where('name', $roleName)->value('id');
            if (! $roleId) {
                continue;
            }
            foreach ($perms as $perm) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'perm' => $perm]);
            }
        }
    }
};
