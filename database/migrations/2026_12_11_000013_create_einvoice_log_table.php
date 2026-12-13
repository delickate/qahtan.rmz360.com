<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `einvoice_log` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('einvoice_log')) {
            return;
        }

        Schema::create('einvoice_log', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('voucher_id');
            $table->string('action', 20)->nullable();
            $table->string('status', 20)->nullable();
            $table->string('einv_id', 80)->nullable();
            $table->text('message')->nullable();
            $table->longText('payload')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index('voucher_id', 'ix_einv');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
