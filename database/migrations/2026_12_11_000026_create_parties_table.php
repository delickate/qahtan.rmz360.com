<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `parties` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('parties')) {
            return;
        }

        Schema::create('parties', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('account_id');
            $table->string('code', 30);
            $table->string('name', 150);
            $table->enum('party_type', ['customer', 'supplier', 'both', 'worker']);
            $table->string('worker_role', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('country', 60)->nullable()->default('UAE');
            $table->string('emirate', 40)->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('mobile', 60)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('trn', 30)->nullable();
            $table->boolean('vat_registered')->nullable()->default(false);
            $table->boolean('trn_verified')->nullable()->default(false);
            $table->boolean('is_foreign')->nullable()->default(false);
            $table->boolean('is_walkin')->nullable()->default(false);
            $table->string('customer_class', 20)->nullable()->default('retail');
            $table->decimal('credit_limit', 18, 2)->nullable()->default('0.00');
            $table->integer('payment_terms')->nullable()->default(0);
            $table->string('currency', 5)->nullable()->default('AED');
            $table->integer('branch_id')->nullable();
            $table->string('contact_person', 120)->nullable();
            $table->string('id_type', 30)->nullable();
            $table->string('id_number', 60)->nullable();
            $table->string('nationality', 60)->nullable();
            $table->text('remarks')->nullable();
            $table->boolean('is_active')->nullable()->default(true);
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->string('ring_size', 20)->nullable();
            $table->date('birthday')->nullable();
            $table->date('anniversary')->nullable();
            $table->boolean('marketing_consent')->nullable()->default(false);
            $table->date('id_expiry')->nullable();
            $table->string('id_copy_path', 500)->nullable();
            $table->string('risk_rating', 10)->nullable()->default('low');
            $table->string('bank_name', 80)->nullable();
            $table->string('bank_account_no', 40)->nullable();
            $table->string('bank_iban', 40)->nullable();
            $table->string('bank_swift', 20)->nullable();
            $table->json('bank_pending')->nullable();

            $table->unique('account_id', 'account_id');
            $table->unique('code', 'code');
            $table->index('name', 'ix_party_name');
            $table->index('trn', 'ix_party_trn');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
