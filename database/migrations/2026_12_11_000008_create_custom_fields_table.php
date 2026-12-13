<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `custom_fields` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('custom_fields')) {
            return;
        }

        Schema::create('custom_fields', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->char('division_code', 1);
            $table->string('field_key', 40);
            $table->string('label', 80);
            $table->enum('field_type', ['text', 'number', 'date', 'select', 'textarea', 'checkbox'])->nullable()->default('text');
            $table->text('options')->nullable();
            $table->boolean('is_searchable')->nullable()->default(false);
            $table->integer('sort_order')->nullable()->default(0);
            $table->boolean('is_active')->nullable()->default(true);

            $table->unique(['division_code', 'field_key'], 'uq_cf');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
