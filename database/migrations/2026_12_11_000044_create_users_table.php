<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `users` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            return;
        }

        Schema::create('users', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('username', 50);
            $table->string('password_hash', 100);
            $table->string('full_name', 120)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->integer('role_id');
            $table->boolean('all_branches')->nullable()->default(false);
            $table->integer('default_branch_id')->nullable();
            $table->boolean('is_active')->nullable()->default(true);
            $table->boolean('must_change_password')->nullable()->default(false);
            $table->string('security_question', 200)->nullable();
            $table->string('security_answer_hash', 100)->nullable();
            $table->string('approval_pin_hash', 100)->nullable();
            $table->integer('failed_attempts')->nullable()->default(0);
            $table->dateTime('locked_until')->nullable();
            $table->dateTime('last_login')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->unique('username', 'username');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
