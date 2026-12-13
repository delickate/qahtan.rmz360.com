<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `metal_types` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('metal_types')) {
            return;
        }

        Schema::create('metal_types', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('code', 10);
            $table->string('name', 40);
            $table->string('unit', 10)->nullable()->default('GMS');
            $table->integer('inventory_account_id')->nullable();
            $table->integer('sales_account_id')->nullable();
            $table->integer('cogs_account_id')->nullable();
            $table->integer('purchase_account_id')->nullable();
            $table->decimal('current_rate', 14, 4)->nullable()->default('0.0000');
            $table->boolean('is_active')->nullable()->default(true);
            $table->integer('sort_order')->nullable()->default(0);

            $table->unique('code', 'code');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
