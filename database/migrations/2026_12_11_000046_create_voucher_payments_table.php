<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `voucher_payments` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('voucher_payments')) {
            return;
        }

        Schema::create('voucher_payments', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('voucher_id');
            $table->integer('method_id');
            $table->integer('account_id')->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('currency', 5)->nullable()->default('AED');
            $table->decimal('exchange_rate', 18, 6)->nullable()->default('1.000000');
            $table->decimal('base_amount', 18, 2)->nullable()->default('0.00');
            $table->string('cheque_no', 40)->nullable();
            $table->date('cheque_date')->nullable();
            $table->string('bank_name', 80)->nullable();
            $table->string('reference', 80)->nullable();
            $table->integer('pdc_id')->nullable();
            $table->integer('metal_type_id')->nullable();
            $table->decimal('purity', 6, 1)->nullable();
            $table->decimal('weight', 14, 3)->nullable()->default('0.000');
            $table->decimal('commission', 18, 2)->nullable()->default('0.00');

            $table->index('voucher_id', 'ix_vp');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
