<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `products` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            return;
        }

        Schema::create('products', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('code', 40);
            $table->char('division_code', 1);
            $table->string('description', 255)->nullable();
            $table->integer('cost_centre_id')->nullable();
            $table->string('category', 80)->nullable();
            $table->string('brand', 80)->nullable();
            $table->string('product_type', 80)->nullable();
            $table->enum('item_condition', ['new', 'second_hand'])->nullable()->default('new');
            $table->enum('origin', ['purchased', 'manufactured', 'opening', 'imported', 'consignment_in'])->nullable()->default('purchased');
            $table->boolean('is_object_of_art')->nullable()->default(false);
            $table->integer('metal_type_id')->nullable();
            $table->decimal('purity', 6, 1)->nullable();
            $table->decimal('gross_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('net_wt', 14, 3)->nullable()->default('0.000');
            $table->decimal('stone_wt', 12, 3)->nullable()->default('0.000');
            $table->decimal('diamond_wt', 12, 3)->nullable()->default('0.000');
            $table->decimal('colorstone_wt', 12, 3)->nullable()->default('0.000');
            $table->decimal('carat_wt', 12, 3)->nullable()->default('0.000');
            $table->integer('pcs')->nullable()->default(1);
            $table->string('certificate_no', 60)->nullable();
            $table->string('laboratory', 60)->nullable();
            $table->date('certificate_date')->nullable();
            $table->string('serial_no', 80)->nullable();
            $table->string('model_no', 80)->nullable();
            $table->date('purchase_date')->nullable();
            $table->integer('supplier_id')->nullable();
            $table->string('purchase_invoice_no', 60)->nullable();
            $table->decimal('cost', 18, 2)->nullable()->default('0.00');
            $table->string('tag_description', 255)->nullable();
            $table->decimal('tag_amount', 18, 2)->nullable()->default('0.00');
            $table->decimal('selling_amount', 18, 2)->nullable()->default('0.00');
            $table->decimal('tag_price', 18, 2)->nullable()->default('0.00');
            $table->integer('branch_id')->nullable();
            $table->integer('location_id')->nullable();
            $table->date('expected_return_date')->nullable();
            $table->string('picture_path', 255)->nullable();
            $table->string('barcode', 60)->nullable();
            $table->text('remarks')->nullable();
            $table->enum('status', ['draft', 'available', 'reserved', 'sold', 'consignment', 'in_manufacturing', 'in_transit', 'returned', 'damaged', 'dismantled', 'consumed'])->nullable()->default('draft');
            $table->enum('ownership', ['own', 'consignment_in'])->nullable()->default('own');
            $table->integer('consignee_id')->nullable();
            $table->integer('job_card_id')->nullable();
            $table->json('attrs')->nullable();
            $table->integer('created_by')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->integer('updated_by')->nullable();
            $table->timestamp('updated_at')->nullable()->useCurrentOnUpdate();

            $table->unique('code', 'code');
            $table->fullText(['description', 'tag_description'], 'ft_prod');
            $table->index('barcode', 'ix_prod_barcode');
            $table->index('branch_id', 'ix_prod_branch');
            $table->index('certificate_no', 'ix_prod_cert');
            $table->index(['division_code', 'status'], 'ix_prod_div');
            $table->index('serial_no', 'ix_prod_serial');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
