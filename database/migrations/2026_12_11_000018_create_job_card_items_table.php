<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `job_card_items` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('job_card_items')) {
            return;
        }

        Schema::create('job_card_items', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('job_card_id');
            $table->enum('item_kind', ['metal', 'product', 'labour', 'metal_return']);
            $table->integer('product_id')->nullable();
            $table->integer('metal_type_id')->nullable();
            $table->integer('purity_id')->nullable();
            $table->decimal('purity', 6, 1)->nullable();
            $table->string('metal_form', 20)->nullable();
            $table->string('charge_type', 30)->nullable();
            $table->integer('worker_id')->nullable();
            $table->string('description', 255)->nullable();
            $table->decimal('pcs', 12, 3)->nullable()->default('0.000');
            $table->decimal('gross_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('pure_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('carat', 12, 3)->nullable()->default('0.000');
            $table->decimal('rate', 18, 4)->nullable()->default('0.0000');
            $table->decimal('cost', 18, 2)->nullable()->default('0.00');

            $table->index('job_card_id', 'ix_jci');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
