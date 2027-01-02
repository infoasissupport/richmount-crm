<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->string('transfer_type')->default('internal')->after('transfer_number');
            $table->unsignedBigInteger('to_user_id')->nullable()->change();
            $table->foreignId('company_card_id')
                ->nullable()
                ->after('to_user_id')
                ->constrained('company_cards')
                ->nullOnDelete();

            $table->index('transfer_type');
        });
    }

    public function down(): void
    {
        Schema::table('transfers', function (Blueprint $table) {
            $table->dropIndex(['transfer_type']);
            $table->dropConstrainedForeignId('company_card_id');
            $table->dropColumn('transfer_type');
            $table->unsignedBigInteger('to_user_id')->nullable(false)->change();
        });
    }
};
