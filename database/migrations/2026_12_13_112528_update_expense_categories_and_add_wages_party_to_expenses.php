<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * New expense types: old keys are renamed to their new type, and wages get the party's name.
 */
return new class extends Migration
{
    /**
     * @var array<string, string> old key => new key
     */
    private const RENAMES = [
        'materials' => 'purchase',
        'tools' => 'asset_purchase',
        'labor' => 'wages',
        'miscellaneous' => 'other',
    ];

    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('wages_party', 150)->nullable()->after('category');
        });

        foreach (self::RENAMES as $old => $new) {
            DB::table('expenses')->where('category', $old)->update(['category' => $new]);
        }
    }

    public function down(): void
    {
        foreach (self::RENAMES as $old => $new) {
            DB::table('expenses')->where('category', $new)->update(['category' => $old]);
        }
        DB::table('expenses')->where('category', 'parking')->update(['category' => 'transport']);

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn('wages_party');
        });
    }
};
