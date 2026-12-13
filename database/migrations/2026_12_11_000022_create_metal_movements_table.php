<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `metal_movements` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('metal_movements')) {
            return;
        }

        Schema::create('metal_movements', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigInteger('id', true);
            $table->integer('voucher_id')->nullable();
            $table->string('voucher_type', 10)->nullable();
            $table->string('voucher_no', 30)->nullable();
            $table->integer('line_id')->nullable();
            $table->integer('job_card_id')->nullable();
            $table->date('move_date');
            $table->integer('fy_id');
            $table->integer('branch_id');
            $table->integer('location_id')->nullable();
            $table->integer('party_id')->nullable();
            $table->integer('metal_type_id');
            $table->integer('purity_id')->nullable();
            $table->decimal('purity', 6, 1);
            $table->string('metal_form', 20)->nullable()->default('scrap');
            $table->tinyInteger('direction');
            $table->decimal('gross_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('pure_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('rate', 18, 4)->nullable()->default('0.0000');
            $table->decimal('value', 18, 2)->nullable()->default('0.00');
            $table->string('movement_type', 30)->nullable();
            $table->string('remarks', 255)->nullable();
            $table->boolean('reversed')->nullable()->default(false);
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index(['metal_type_id', 'branch_id', 'move_date'], 'ix_mm');
            $table->index('job_card_id', 'ix_mm_job');
            $table->index('voucher_id', 'ix_mm_v');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
