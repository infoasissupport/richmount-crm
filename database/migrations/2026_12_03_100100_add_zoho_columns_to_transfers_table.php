<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->string('zoho_transfer_id')->nullable()->after('notes');
            $table->string('zoho_status')->default('pending')->after('zoho_transfer_id');
        });
    }

    public function down(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->dropColumn(['zoho_transfer_id', 'zoho_status']);
        });
    }
};
