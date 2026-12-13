<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `services` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('services')) {
            return;
        }

        Schema::create('services', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('code', 20);
            $table->string('name', 120);
            $table->decimal('default_rate', 18, 2)->nullable()->default('0.00');
            $table->integer('income_account_id')->nullable();
            $table->integer('expense_account_id')->nullable();
            $table->string('service_kind', 30)->nullable()->default('general');
            $table->boolean('is_active')->nullable()->default(true);

            $table->unique('code', 'code');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
