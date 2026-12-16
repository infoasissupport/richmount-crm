<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Why and by whom a lead was closed by hand (Close Lead on the lead page).
     */
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->text('close_reason')->nullable()->after('lost_reason');
            $table->foreignId('closed_by_id')->nullable()->after('close_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable()->after('closed_by_id');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by_id');
            $table->dropColumn(['close_reason', 'closed_at']);
        });
    }
};
