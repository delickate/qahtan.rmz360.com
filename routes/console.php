<?php

use App\Erp\Installer;
use Illuminate\Support\Facades\Artisan;

Artisan::command('qj:install', function () {
    $this->info('Installing Qahtan Jewellery ERP database on ' . config('database.connections.mysql.database') . ' ...');
    Installer::run(fn ($m) => $this->line('  ' . $m));
    $this->info('Done. Open the website and log in (e.g. admin / Admin@123).');
})->purpose('Create the ERP tables and master data (safe to run on an existing database)');
