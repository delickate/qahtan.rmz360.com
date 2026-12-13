<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `gl_entries` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gl_entries')) {
            return;
        }

        Schema::create('gl_entries', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigInteger('id', true);
            $table->integer('voucher_id')->nullable();
            $table->string('voucher_type', 10)->nullable();
            $table->string('voucher_no', 30)->nullable();
            $table->date('entry_date');
            $table->integer('fy_id');
            $table->integer('branch_id');
            $table->integer('account_id');
            $table->decimal('debit', 18, 2)->nullable()->default('0.00');
            $table->decimal('credit', 18, 2)->nullable()->default('0.00');
            $table->string('currency', 5)->nullable()->default('AED');
            $table->decimal('fc_debit', 18, 2)->nullable()->default('0.00');
            $table->decimal('fc_credit', 18, 2)->nullable()->default('0.00');
            $table->integer('metal_type_id')->nullable();
            $table->decimal('metal_debit', 14, 3)->nullable()->default('0.000');
            $table->decimal('metal_credit', 14, 3)->nullable()->default('0.000');
            $table->integer('cost_centre_id')->nullable();
            $table->integer('party_id')->nullable();
            $table->string('narration', 500)->nullable();
            $table->boolean('is_opening')->nullable()->default(false);
            $table->boolean('is_closing')->nullable()->default(false);
            $table->boolean('cancelled')->nullable()->default(false);
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index(['account_id', 'entry_date'], 'ix_gl_acc');
            $table->index('branch_id', 'ix_gl_branch');
            $table->index('entry_date', 'ix_gl_date');
            $table->index('voucher_id', 'ix_gl_v');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
