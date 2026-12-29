<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = config('permission.table_names.roles', 'roles');

        if (! Schema::hasColumn($tableName, 'display_name')) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('display_name', 100)->nullable()->after('name');
            });
        }

        $defaults = [
            'super_admin' => 'Super Admin',
            'estimation' => 'Estimation User',
            'engineer' => 'Project Engineer',
            'accountant' => 'Accountant',
        ];

        foreach ($defaults as $name => $displayName) {
            DB::table($tableName)
                ->where('name', $name)
                ->whereNull('display_name')
                ->update(['display_name' => $displayName]);
        }
    }

    public function down(): void
    {
        $tableName = config('permission.table_names.roles', 'roles');

        if (Schema::hasColumn($tableName, 'display_name')) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('display_name');
            });
        }
    }
};
