<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `tax_categories` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tax_categories')) {
            return;
        }

        Schema::create('tax_categories', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('code', 10);
            $table->string('name', 80);
            $table->enum('kind', ['standard', 'zero', 'exempt', 'rcm', 'oos', 'import_rcm']);
            $table->decimal('rate', 6, 3)->nullable()->default('0.000');
            $table->string('invoice_wording', 255)->nullable();
            $table->string('vat_return_box', 20)->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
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
