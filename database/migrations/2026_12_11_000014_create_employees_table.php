<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP table `employees` (shared with the desktop application). Guarded with hasTable() so running
 * migrations against an existing shared database never alters or drops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employees')) {
            return;
        }

        Schema::create('employees', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->integer('id', true);
            $table->string('emp_code', 20);
            $table->string('full_name', 120);
            $table->integer('branch_id')->nullable();
            $table->string('department', 60)->nullable();
            $table->string('designation', 60)->nullable();
            $table->string('nationality', 60)->nullable();
            $table->date('dob')->nullable();
            $table->date('joining_date')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('passport_no', 40)->nullable();
            $table->date('passport_expiry')->nullable();
            $table->string('emirates_id', 40)->nullable();
            $table->date('emirates_id_expiry')->nullable();
            $table->string('visa_no', 40)->nullable();
            $table->date('visa_expiry')->nullable();
            $table->string('labour_card_no', 40)->nullable();
            $table->date('labour_card_expiry')->nullable();
            $table->decimal('basic_salary', 18, 2)->nullable()->default('0.00');
            $table->decimal('allowances', 18, 2)->nullable()->default('0.00');
            $table->string('bank_name', 80)->nullable();
            $table->string('iban', 40)->nullable();
            $table->enum('status', ['active', 'on_leave', 'resigned', 'terminated'])->nullable()->default('active');
            $table->text('remarks')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->unique('emp_code', 'emp_code');
        });
    }

    public function down(): void
    {
        // Intentionally not reversible: on the shared database this table holds the company's
        // accounting records and was not created by this migration. Use migrate:fresh on dev only.
    }
};
