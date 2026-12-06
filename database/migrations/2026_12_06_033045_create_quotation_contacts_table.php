<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Company-wide saved "Point of Contact" details for quotations.
     */
    public function up(): void
    {
        Schema::create('quotation_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('position', 120)->nullable();
            $table->string('phone', 40)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_contacts');
    }
};
