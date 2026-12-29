<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('branches', 'number_prefix')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->string('number_prefix', 16)->nullable()->after('code');
            });
        }

        $updates = [
            1 => [
                'name' => 'Head Office',
                'short_name' => 'Head Office',
                'code' => 'RMC',
                'number_prefix' => 'RMC',
            ],
            2 => [
                'name' => 'Branch 1 (R & A)',
                'short_name' => 'Branch 1 (R & A)',
                'code' => 'RMW',
                'number_prefix' => 'RMW',
            ],
            3 => [
                'name' => 'Branch 2 (N & R)',
                'short_name' => 'Branch 2 (N & R)',
                'code' => 'RMA',
                'number_prefix' => 'RMA',
            ],
        ];

        foreach ($updates as $id => $attributes) {
            if (DB::table('branches')->where('id', $id)->exists()) {
                DB::table('branches')->where('id', $id)->update($attributes);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('branches', 'number_prefix')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->dropColumn('number_prefix');
            });
        }
    }
};
