<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `audit_logs` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('audit_logs')) {
            return;
        }

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigInteger('id', true);
            $table->integer('user_id')->nullable();
            $table->string('username', 50)->nullable();
            $table->integer('branch_id')->nullable();
            $table->string('action', 40);
            $table->string('entity', 60)->nullable();
            $table->string('entity_id', 60)->nullable();
            $table->json('details')->nullable();
            $table->string('pc_name', 80)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index('created_at', 'ix_audit_date');
            $table->index(['entity', 'entity_id'], 'ix_audit_entity');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
