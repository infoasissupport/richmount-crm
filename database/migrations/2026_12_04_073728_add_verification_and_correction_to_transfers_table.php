<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Engineer-to-engineer transfers: receiver approval, then Accountant verification
     * with an optional amount correction. `amount` is the final amount; `original_amount`
     * keeps what the sender submitted.
     */
    public function up(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->decimal('original_amount', 14, 2)->nullable()->after('amount');
            $table->text('correction_reason')->nullable()->after('rejection_reason');
            $table->foreignId('corrected_by_id')->nullable()->after('correction_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('corrected_at')->nullable()->after('corrected_by_id');
            $table->text('verification_remarks')->nullable()->after('corrected_at');
            $table->foreignId('receiver_approved_by_id')->nullable()->after('verification_remarks')->constrained('users')->nullOnDelete();
            $table->timestamp('receiver_approved_at')->nullable()->after('receiver_approved_by_id');
        });

        DB::table('transfers')->whereNull('original_amount')->update(['original_amount' => DB::raw('amount')]);
    }

    public function down(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('corrected_by_id');
            $table->dropConstrainedForeignId('receiver_approved_by_id');
            $table->dropColumn(['original_amount', 'correction_reason', 'corrected_at', 'verification_remarks', 'receiver_approved_at']);
        });
    }
};
