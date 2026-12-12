<?php

use App\Erp\Installer;
use Illuminate\Database\Migrations\Migration;

/**
 * The ERP schema is shared with the desktop application and is created with idempotent SQL
 * (database/sql/schema.sql), so `php artisan migrate` and `php artisan qj:install` are equivalent.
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
