<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Scan of the physical bill attached by Accounts, and the final
     * confirmation that the bill was checked after approval or rejection.
     */
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('physical_bill_file')->nullable()->after('receipt_file');
            $table->foreignId('verified_by_id')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->after('verified_by_id');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by_id');
            $table->dropColumn(['physical_bill_file', 'verified_at']);
        });
    }
};
