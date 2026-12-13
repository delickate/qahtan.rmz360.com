<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `accounts` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accounts')) {
            return;
        }

        Schema::create('accounts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('code', 30);
            $table->string('name', 150);
            $table->enum('type', ['asset', 'liability', 'equity', 'income', 'expense']);
            $table->integer('parent_id')->nullable();
            $table->boolean('is_group')->nullable()->default(false);
            $table->string('sub_type', 30)->nullable();
            $table->string('system_key', 50)->nullable();
            $table->string('currency', 5)->nullable()->default('AED');
            $table->integer('branch_id')->nullable();
            $table->integer('cost_centre_id')->nullable();
            $table->boolean('is_active')->nullable()->default(true);
            $table->string('remarks', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->unique('code', 'code');
            $table->index('parent_id', 'ix_acc_parent');
            $table->unique('system_key', 'system_key');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
