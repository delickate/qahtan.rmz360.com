<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `divisions` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('divisions')) {
            return;
        }

        Schema::create('divisions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->char('code', 1);
            $table->string('name', 60);
            $table->boolean('has_codes')->nullable()->default(true);
            $table->boolean('has_picture')->nullable()->default(true);
            $table->integer('inventory_account_id')->nullable();
            $table->integer('sales_account_id')->nullable();
            $table->integer('cogs_account_id')->nullable();
            $table->integer('cost_centre_id')->nullable();
            $table->integer('sort_order')->nullable()->default(0);
            $table->primary('code');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
