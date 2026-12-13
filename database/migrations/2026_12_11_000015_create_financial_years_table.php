<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `financial_years` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('financial_years')) {
            return;
        }

        Schema::create('financial_years', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('company_id');
            $table->string('name', 20);
            $table->date('start_date');
            $table->date('end_date');
            $table->enum('status', ['open', 'closed'])->nullable()->default('open');
            $table->dateTime('closed_at')->nullable();
            $table->integer('closed_by')->nullable();
            $table->integer('closing_voucher_id')->nullable();

            $table->unique(['company_id', 'name'], 'uq_fy');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
