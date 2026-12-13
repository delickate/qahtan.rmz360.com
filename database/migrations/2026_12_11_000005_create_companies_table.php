<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `companies` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('companies')) {
            return;
        }

        Schema::create('companies', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('code', 20);
            $table->string('name', 150);
            $table->text('address')->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('fax', 60)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('trn', 30)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('base_currency', 5)->nullable()->default('AED');
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->unique('code', 'code');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
