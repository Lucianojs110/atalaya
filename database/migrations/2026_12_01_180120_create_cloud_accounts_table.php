<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cloud_accounts', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('provider', 30);

            $table->text('username');
            $table->text('password');

            $table->boolean('is_active')->default(true);

            $table->timestamp('last_connected_at')->nullable();
            $table->text('last_error')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_accounts');
    }
};
