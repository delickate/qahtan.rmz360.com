<?php

use App\Erp\Installer;
use Illuminate\Database\Migrations\Migration;

/**
 * The ERP tables are created by the 2026_12_11_* migrations (one per table). This runs after them:
 * schema.sql uses CREATE TABLE IF NOT EXISTS so it is a no-op here, and master data is loaded when
 * the database is empty. `php artisan qj:install` remains equivalent for the desktop-shared database.
 * Keep database/sql/schema.sql and the table migrations in sync when the schema changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Installer::run();
    }

    public function down(): void
    {
        // Intentionally not reversible: the database holds the company's accounting records.
    }
};
