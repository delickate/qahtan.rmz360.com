<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `job_cards` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('job_cards')) {
            return;
        }

        Schema::create('job_cards', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('job_no', 30);
            $table->date('job_date');
            $table->integer('fy_id');
            $table->integer('branch_id');
            $table->integer('cost_centre_id')->nullable();
            $table->string('product_code', 40)->nullable();
            $table->integer('product_id')->nullable();
            $table->string('description', 255)->nullable();
            $table->string('category', 80)->nullable();
            $table->string('job_type', 60)->nullable();
            $table->integer('customer_id')->nullable();
            $table->integer('goldsmith_id')->nullable();
            $table->integer('setter_id')->nullable();
            $table->integer('metal_type_id')->nullable();
            $table->decimal('purity', 6, 1)->nullable();
            $table->decimal('finished_gross_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('finished_net_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('finished_stone_wt', 12, 3)->nullable()->default('0.000');
            $table->decimal('metal_cost', 18, 2)->nullable()->default('0.00');
            $table->decimal('diamond_cost', 18, 2)->nullable()->default('0.00');
            $table->decimal('stone_cost', 18, 2)->nullable()->default('0.00');
            $table->decimal('other_cost', 18, 2)->nullable()->default('0.00');
            $table->decimal('labour_cost', 18, 2)->nullable()->default('0.00');
            $table->decimal('total_cost', 18, 2)->nullable()->default('0.00');
            $table->string('tag_description', 255)->nullable();
            $table->decimal('tag_amount', 18, 2)->nullable()->default('0.00');
            $table->decimal('tag_price', 18, 2)->nullable()->default('0.00');
            $table->decimal('selling_price', 18, 2)->nullable()->default('0.00');
            $table->string('picture_path', 255)->nullable();
            $table->text('remarks')->nullable();
            $table->enum('status', ['draft', 'in_progress', 'completed', 'cancelled'])->nullable()->default('draft');
            $table->integer('issue_voucher_id')->nullable();
            $table->integer('complete_voucher_id')->nullable();
            $table->integer('entered_by')->nullable();
            $table->integer('approved_by')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->dateTime('completed_at')->nullable();

            $table->unique('job_no', 'job_no');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
