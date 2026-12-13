<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `product_attachments` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_attachments')) {
            return;
        }

        Schema::create('product_attachments', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->integer('product_id');
            $table->string('file_path', 500);
            $table->string('kind', 30)->nullable()->default('image');
            $table->string('title', 120)->nullable();
            $table->integer('created_by')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index('product_id', 'ix_pa');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
