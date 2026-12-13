<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `metal_rates` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('metal_rates')) {
            return;
        }

        Schema::create('metal_rates', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('metal_type_id');
            $table->date('rate_date');
            $table->decimal('rate', 14, 4);
            $table->string('currency', 5)->nullable()->default('AED');
            $table->integer('created_by')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index(['metal_type_id', 'rate_date'], 'ix_mr');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
