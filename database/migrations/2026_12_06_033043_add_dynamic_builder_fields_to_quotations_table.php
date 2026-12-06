<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dynamic quotation builder: quotation type (PDF layout), client / quote details printed on the PDF,
     * separate payment terms, point of contact, and per-item pricing modes and photo captions.
     */
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->string('quote_type', 20)->nullable()->after('output_type');
            $table->string('client_company', 150)->nullable()->after('quote_type');
            $table->string('client_address', 255)->nullable()->after('client_company');
            $table->string('pr_number', 100)->nullable()->after('client_address');
            $table->string('site_visited_by', 120)->nullable()->after('pr_number');
            $table->string('project_title', 255)->nullable()->after('site_visited_by');
            $table->text('payment_terms')->nullable()->after('terms_conditions');
            $table->string('poc_name', 120)->nullable()->after('payment_terms');
            $table->string('poc_position', 120)->nullable()->after('poc_name');
            $table->string('poc_phone', 40)->nullable()->after('poc_position');
        });

        Schema::table('quotation_line_items', function (Blueprint $table) {
            $table->string('pricing', 12)->default('priced')->after('type');
            $table->boolean('hide_pricing')->default(false)->after('pricing');
            $table->boolean('manual_amount')->default(false)->after('total_amount');
            $table->json('photo_captions')->nullable()->after('photos');
        });
    }

    public function down(): void
    {
        Schema::table('quotation_line_items', function (Blueprint $table) {
            $table->dropColumn(['pricing', 'hide_pricing', 'manual_amount', 'photo_captions']);
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn([
                'quote_type', 'client_company', 'client_address', 'pr_number', 'site_visited_by', 'project_title',
                'payment_terms', 'poc_name', 'poc_position', 'poc_phone',
            ]);
        });
    }
};
