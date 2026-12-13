<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `tax_rules` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tax_rules')) {
            return;
        }

        Schema::create('tax_rules', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('priority')->default(100);
            $table->string('name', 150);
            $table->string('txn_scope', 60)->nullable()->default('any');
            $table->string('line_kind', 30)->nullable()->default('any');
            $table->string('divisions', 40)->nullable()->default('any');
            $table->string('metal_forms', 80)->nullable()->default('any');
            $table->decimal('purity_min', 6, 1)->nullable();
            $table->decimal('purity_max', 6, 1)->nullable();
            $table->enum('party_registered', ['any', 'yes', 'no'])->nullable()->default('any');
            $table->enum('party_foreign', ['any', 'yes', 'no'])->nullable()->default('any');
            $table->string('tax_code', 10);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->string('notes', 255)->nullable();
            $table->boolean('is_active')->nullable()->default(true);
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
