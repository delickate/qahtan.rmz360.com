<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `dismantles` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dismantles')) {
            return;
        }

        Schema::create('dismantles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('doc_no', 30);
            $table->date('doc_date');
            $table->integer('fy_id');
            $table->integer('branch_id');
            $table->integer('product_id');
            $table->decimal('original_cost', 18, 2)->nullable()->default('0.00');
            $table->decimal('recovered_value', 18, 2)->nullable()->default('0.00');
            $table->decimal('wastage_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('wastage_value', 18, 2)->nullable()->default('0.00');
            $table->decimal('charges', 18, 2)->nullable()->default('0.00');
            $table->integer('charges_party_id')->nullable();
            $table->decimal('loss_value', 18, 2)->nullable()->default('0.00');
            $table->integer('voucher_id')->nullable();
            $table->text('remarks')->nullable();
            $table->integer('created_by')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->unique('doc_no', 'doc_no');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
