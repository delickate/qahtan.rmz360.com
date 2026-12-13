<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `voucher_types` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('voucher_types')) {
            return;
        }

        Schema::create('voucher_types', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->string('code', 10);
            $table->string('name', 80);
            $table->string('category', 30);
            $table->string('menu_group', 40)->nullable();
            $table->string('prefix', 10);
            $table->string('tax_scope', 20)->nullable()->default('none');
            $table->string('party_kind', 20)->nullable()->default('any');
            $table->boolean('is_return')->nullable()->default(false);
            $table->string('return_of', 60)->nullable();
            $table->string('footer_wording', 255)->nullable();
            $table->boolean('requires_approval')->nullable()->default(false);
            $table->string('allowed_lines', 80)->nullable()->default('product,metal,service');
            $table->boolean('is_active')->nullable()->default(true);
            $table->integer('sort_order')->nullable()->default(0);
            $table->string('shortcut', 20)->nullable();
            $table->primary('code');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
