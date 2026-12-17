<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->string('quote_number')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Non-destructive: cannot revert nullable quote_number cleanly while null draft rows exist.
    }
};
