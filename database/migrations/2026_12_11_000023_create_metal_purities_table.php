<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `metal_purities` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('metal_purities')) {
            return;
        }

        Schema::create('metal_purities', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('metal_type_id');
            $table->string('code', 20);
            $table->string('name', 60);
            $table->decimal('std_purity', 6, 1);
            $table->decimal('min_purity', 6, 1);
            $table->decimal('max_purity', 6, 1);
            $table->boolean('is_scrap')->nullable()->default(false);
            $table->integer('sort_order')->nullable()->default(0);
            $table->boolean('is_active')->nullable()->default(true);

            $table->unique(['metal_type_id', 'code'], 'uq_pur');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
