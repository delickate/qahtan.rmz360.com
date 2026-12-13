<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `voucher_lines` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('voucher_lines')) {
            return;
        }

        Schema::create('voucher_lines', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('voucher_id');
            $table->integer('line_no');
            $table->enum('line_kind', ['product', 'metal', 'service', 'account', 'charge']);
            $table->integer('product_id')->nullable();
            $table->char('division_code', 1)->nullable();
            $table->integer('metal_type_id')->nullable();
            $table->integer('purity_id')->nullable();
            $table->decimal('purity', 6, 1)->nullable();
            $table->string('metal_form', 20)->nullable();
            $table->integer('service_id')->nullable();
            $table->integer('account_id')->nullable();
            $table->string('description', 255)->nullable();
            $table->decimal('pcs', 12, 3)->nullable()->default('0.000');
            $table->decimal('gross_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('net_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('pure_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('stone_wt', 12, 3)->nullable()->default('0.000');
            $table->decimal('carat', 12, 3)->nullable()->default('0.000');
            $table->enum('rate_basis', ['lump', 'pcs', 'gram', 'pure', 'carat'])->nullable()->default('lump');
            $table->decimal('rate', 18, 4)->nullable()->default('0.0000');
            $table->decimal('metal_amount', 18, 2)->nullable()->default('0.00');
            $table->decimal('making_rate', 18, 4)->nullable()->default('0.0000');
            $table->decimal('making_amount', 18, 2)->nullable()->default('0.00');
            $table->decimal('amount', 18, 2)->nullable()->default('0.00');
            $table->decimal('discount', 18, 2)->nullable()->default('0.00');
            $table->decimal('taxable', 18, 2)->nullable()->default('0.00');
            $table->string('tax_code', 10)->nullable();
            $table->string('tax_kind', 15)->nullable();
            $table->decimal('vat_rate', 6, 3)->nullable()->default('0.000');
            $table->decimal('vat_amount', 18, 2)->nullable()->default('0.00');
            $table->decimal('rcm_amount', 18, 2)->nullable()->default('0.00');
            $table->boolean('tax_overridden')->nullable()->default(false);
            $table->decimal('total', 18, 2)->nullable()->default('0.00');
            $table->decimal('cost', 18, 2)->nullable()->default('0.00');
            $table->decimal('debit', 18, 2)->nullable()->default('0.00');
            $table->decimal('credit', 18, 2)->nullable()->default('0.00');
            $table->integer('cost_centre_id')->nullable();
            $table->integer('source_line_id')->nullable();
            $table->decimal('returned_pcs', 12, 3)->nullable()->default('0.000');
            $table->decimal('returned_wt', 14, 3)->nullable()->default('0.000');
            $table->string('remarks', 255)->nullable();
            $table->json('extra')->nullable();

            $table->index('product_id', 'ix_vl_p');
            $table->index('source_line_id', 'ix_vl_src');
            $table->index('voucher_id', 'ix_vl_v');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
