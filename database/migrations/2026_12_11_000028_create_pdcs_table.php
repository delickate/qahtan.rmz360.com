<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `pdcs` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pdcs')) {
            return;
        }

        Schema::create('pdcs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('voucher_id');
            $table->enum('direction', ['receipt', 'issue']);
            $table->integer('party_id')->nullable();
            $table->integer('branch_id');
            $table->string('cheque_no', 40)->nullable();
            $table->date('cheque_date');
            $table->string('bank_name', 80)->nullable();
            $table->decimal('amount', 18, 2);
            $table->integer('bank_account_id')->nullable();
            $table->enum('status', ['pending', 'deposited', 'cleared', 'bounced', 'cancelled', 'returned'])->nullable()->default('pending');
            $table->date('status_date')->nullable();
            $table->integer('settle_voucher_id')->nullable();
            $table->string('remarks', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index(['status', 'cheque_date'], 'ix_pdc');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
