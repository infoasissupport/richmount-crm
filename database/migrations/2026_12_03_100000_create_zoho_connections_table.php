<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zoho_connections', function (Blueprint $table) {
            $table->id();
            $table->string('client_id')->nullable();
            $table->text('client_secret')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->string('api_domain')->default('https://www.zohoapis.com');
            $table->string('accounts_server')->default('https://accounts.zoho.com');
            $table->string('organization_id')->nullable();
            $table->string('organization_name')->nullable();
            $table->json('organizations')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->foreignId('connected_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zoho_connections');
    }
};
