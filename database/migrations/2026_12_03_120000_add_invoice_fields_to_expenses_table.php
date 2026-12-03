<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extra fields printed on supplier tax invoices (LPO No., Terms, Job Details).
     */
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('lpo_number', 100)->nullable()->after('bill_number');
            $table->string('payment_terms', 100)->nullable()->after('lpo_number');
            $table->string('job_reference', 100)->nullable()->after('payment_terms');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn(['lpo_number', 'payment_terms', 'job_reference']);
        });
    }
};
