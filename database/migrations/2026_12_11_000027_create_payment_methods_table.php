<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `payment_methods` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_methods')) {
            return;
        }

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('code', 20);
            $table->string('name', 60);
            $table->enum('kind', ['cash', 'bank', 'card', 'cheque', 'pdc', 'other', 'metal']);
            $table->integer('account_id')->nullable();
            $table->decimal('commission_pct', 6, 3)->nullable()->default('0.000');
            $table->boolean('is_active')->nullable()->default(true);
            $table->integer('sort_order')->nullable()->default(0);

            $table->unique('code', 'code');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
