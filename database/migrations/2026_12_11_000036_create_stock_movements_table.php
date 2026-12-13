<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `stock_movements` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_movements')) {
            return;
        }

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigInteger('id', true);
            $table->integer('product_id');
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
            $table->tinyInteger('direction');
            $table->decimal('pcs', 12, 3)->nullable()->default('0.000');
            $table->decimal('weight', 14, 3)->nullable()->default('0.000');
            $table->decimal('carat', 12, 3)->nullable()->default('0.000');
            $table->decimal('cost', 18, 2)->nullable()->default('0.00');
            $table->decimal('amount', 18, 2)->nullable()->default('0.00');
            $table->string('status_after', 20)->nullable();
            $table->string('prev_status', 20)->nullable();
            $table->integer('prev_branch_id')->nullable();
            $table->integer('prev_consignee_id')->nullable();
            $table->boolean('reversed')->nullable()->default(false);
            $table->string('movement_type', 30)->nullable();
            $table->string('remarks', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index('move_date', 'ix_sm_date');
            $table->index(['product_id', 'move_date'], 'ix_sm_p');
            $table->index('voucher_id', 'ix_sm_v');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
