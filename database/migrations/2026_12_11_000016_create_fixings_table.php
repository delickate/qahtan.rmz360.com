<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `fixings` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fixings')) {
            return;
        }

        Schema::create('fixings', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('voucher_id');
            $table->enum('fix_type', ['purchase', 'sale']);
            $table->integer('party_id');
            $table->integer('metal_type_id');
            $table->decimal('fixed_wt', 14, 3);
            $table->decimal('rate', 18, 4);
            $table->decimal('amount', 18, 2);
            $table->string('currency', 5)->nullable()->default('AED');
            $table->integer('related_voucher_id')->nullable();
            $table->enum('status', ['active', 'cancelled'])->nullable()->default('active');
            $table->integer('cancelled_by')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();

            $table->index(['party_id', 'metal_type_id'], 'ix_fix');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
