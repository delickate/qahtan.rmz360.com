<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `vouchers` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vouchers')) {
            return;
        }

        Schema::create('vouchers', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('voucher_type', 10);
            $table->string('voucher_no', 30);
            $table->date('voucher_date');
            $table->integer('fy_id');
            $table->integer('branch_id');
            $table->integer('to_branch_id')->nullable();
            $table->integer('party_id')->nullable();
            $table->string('party_name', 150)->nullable();
            $table->text('party_address')->nullable();
            $table->string('party_phone', 60)->nullable();
            $table->string('party_trn', 30)->nullable();
            $table->boolean('party_registered')->nullable()->default(false);
            $table->string('party_country', 60)->nullable();
            $table->string('currency', 5)->nullable()->default('AED');
            $table->decimal('exchange_rate', 18, 6)->nullable()->default('1.000000');
            $table->integer('salesperson_id')->nullable();
            $table->integer('cost_centre_id')->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('supplier_invoice_no', 60)->nullable();
            $table->date('supplier_invoice_date')->nullable();
            $table->integer('payment_terms')->nullable()->default(0);
            $table->date('due_date')->nullable();
            $table->text('narration')->nullable();
            $table->decimal('gross_total', 18, 2)->nullable()->default('0.00');
            $table->decimal('discount_total', 18, 2)->nullable()->default('0.00');
            $table->decimal('taxable_total', 18, 2)->nullable()->default('0.00');
            $table->decimal('vat_total', 18, 2)->nullable()->default('0.00');
            $table->decimal('rcm_total', 18, 2)->nullable()->default('0.00');
            $table->decimal('exempt_total', 18, 2)->nullable()->default('0.00');
            $table->decimal('zero_total', 18, 2)->nullable()->default('0.00');
            $table->decimal('charges_total', 18, 2)->nullable()->default('0.00');
            $table->decimal('round_off', 18, 2)->nullable()->default('0.00');
            $table->decimal('net_total', 18, 2)->nullable()->default('0.00');
            $table->decimal('paid_total', 18, 2)->nullable()->default('0.00');
            $table->decimal('base_net_total', 18, 2)->nullable()->default('0.00');
            $table->integer('metal_type_id')->nullable();
            $table->decimal('metal_weight', 14, 3)->nullable()->default('0.000');
            $table->enum('status', ['draft', 'posted', 'cancelled', 'reversed'])->nullable()->default('draft');
            $table->enum('approval_status', ['none', 'pending', 'approved', 'rejected'])->nullable()->default('none');
            $table->integer('approved_by')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->integer('posted_by')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->integer('linked_voucher_id')->nullable();
            $table->integer('converted_voucher_id')->nullable();
            $table->integer('reversal_of_id')->nullable();
            $table->string('footer_wording', 255)->nullable();
            $table->enum('transfer_status', ['none', 'in_transit', 'received', 'returned'])->nullable()->default('none');
            $table->integer('received_by')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->json('extra')->nullable();
            $table->string('einv_status', 20)->nullable()->default('not_sent');
            $table->string('einv_id', 80)->nullable();
            $table->integer('created_by')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->integer('updated_by')->nullable();
            $table->timestamp('updated_at')->nullable()->useCurrentOnUpdate();

            $table->index('branch_id', 'ix_v_branch');
            $table->index('voucher_date', 'ix_v_date');
            $table->index('linked_voucher_id', 'ix_v_link');
            $table->index('party_id', 'ix_v_party');
            $table->unique(['voucher_type', 'voucher_no'], 'uq_voucher');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
