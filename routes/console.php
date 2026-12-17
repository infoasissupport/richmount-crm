<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('app:clear-dummy-data', function () {
    $this->info('Cleaning up all transactional records...');

    $tables = [
        'invoice_payments',
        'invoice_items',
        'invoices',
        'work_completion_photos',
        'work_completion_certificates',
        'purchase_order_items',
        'purchase_orders',
        'project_documents',
        'project_activities',
        'projects',
        'quotation_line_items',
        'quotation_attachments',
        'quotation_histories',
        'quotation_templates',
        'quotation_contacts',
        'quotations',
        'lead_attachments',
        'lead_comments',
        'lead_activities',
        'leads',
        'expense_items',
        'expenses',
        'vendors',
        'transfers',
        'vehicles',
        'company_cards',
        'notifications',
        'zoho_sync_logs',
        'audit_logs',
    ];

    Schema::disableForeignKeyConstraints();
    foreach ($tables as $tbl) {
        if (Schema::hasTable($tbl)) {
            DB::table($tbl)->truncate();
            $this->line("  ✓ Truncated table: {$tbl}");
        }
    }
    if (Schema::hasTable('users') && Schema::hasColumn('users', 'cash_balance')) {
        DB::table('users')->update(['cash_balance' => 0]);
        $this->line('  ✓ Reset users.cash_balance to 0');
    }
    Schema::enableForeignKeyConstraints();

    app()[PermissionRegistrar::class]->forgetCachedPermissions();

    $this->info('Database cleared successfully! Users, roles, permissions, and branches were preserved.');
})->purpose('Clear all transactional data while preserving users, roles, permissions, and branches');

