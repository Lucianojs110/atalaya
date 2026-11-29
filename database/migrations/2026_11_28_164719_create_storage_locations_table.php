<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_locations', function (Blueprint $table) {
            $table->id();

            // Identificación
            $table->string('name');
            $table->string('driver', 30)->default('local');
            $table->string('disk')->unique();

            // Almacenamiento local
            $table->string('root_path')->nullable();

            // Almacenamiento remoto
            $table->string('bucket')->nullable();
            $table->string('region')->nullable();
            $table->string('endpoint')->nullable();

            // Credenciales encriptadas
            $table->text('access_key')->nullable();
            $table->text('secret_key')->nullable();

            // Capacidad
            $table->unsignedBigInteger('capacity_bytes')->nullable();
            $table->unsignedBigInteger('used_bytes')->default(0);
            $table->unsignedBigInteger('available_bytes')->nullable();

            // Configuración
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);

            $table->string('status', 30)->default('unknown');

            $table->timestamp('last_checked_at')->nullable();

            $table->text('last_error')->nullable();
            $table->json('settings')->nullable();

            $table->timestamps();

            $table->index(['is_active', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_locations');
    }
};
