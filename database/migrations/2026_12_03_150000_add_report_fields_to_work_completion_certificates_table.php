<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Work Completion Report (RMC-WCR form): header details, job types, inspection check points,
 * scope lines, signatories and site photos (a plain grid, or before / after pairs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_completion_certificates', function (Blueprint $table) {
            $table->string('property')->nullable()->after('work_description');
            $table->string('location')->nullable()->after('property');
            $table->string('work_summary', 500)->nullable()->after('location');
            $table->json('job_types')->nullable()->after('work_summary');
            $table->string('job_type_other', 100)->nullable()->after('job_types');
            $table->json('checklist')->nullable()->after('job_type_other');
            $table->json('scope_items')->nullable()->after('checklist');
            $table->text('inspector_comments')->nullable()->after('scope_items');
            $table->string('rm_representative_name', 150)->nullable()->after('engineer_id');
            $table->string('rm_manager_name', 150)->nullable()->after('rm_representative_name');
            $table->string('client_manager_name', 150)->nullable()->after('client_representative_title');
            $table->string('photo_layout', 20)->default('grid')->after('inspector_comments'); // grid | before_after
        });

        Schema::create('work_completion_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_completion_certificate_id')->constrained('work_completion_certificates')->cascadeOnDelete();
            $table->string('file_path');
            $table->string('position', 10)->default('photo'); // photo (grid) | before | after
            $table->unsignedSmallInteger('pair_index')->default(0); // before/after row number
            $table->string('caption', 150)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['work_completion_certificate_id', 'sort_order'], 'wcp_cert_sort_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_completion_photos');

        Schema::table('work_completion_certificates', function (Blueprint $table) {
            $table->dropColumn([
                'property', 'location', 'work_summary', 'job_types', 'job_type_other', 'checklist',
                'scope_items', 'inspector_comments', 'rm_representative_name', 'rm_manager_name',
                'client_manager_name', 'photo_layout',
            ]);
        });
    }
};
