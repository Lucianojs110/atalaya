<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cameras', function (Blueprint $table) {
            $table->id();

            $table->foreignId('device_id')
                ->constrained('devices')
                ->restrictOnDelete();

            // Identificación
            $table->string('name');
            $table->unsignedSmallInteger('channel')->default(1);
            $table->text('description')->nullable();
            $table->string('location')->nullable();

            // Características
            $table->boolean('has_audio')->default(false);
            $table->boolean('supports_ptz')->default(false);

            // Capacidades de detección
            $table->boolean('supports_motion_detection')->default(false);
            $table->boolean('supports_person_detection')->default(false);
            $table->boolean('supports_vehicle_detection')->default(false);

            // Capacidades de disuasión
            $table->boolean('supports_siren')->default(false);
            $table->boolean('supports_light')->default(false);

            // Visualización
            $table->string('snapshot_path')->nullable();
            $table->unsignedInteger('sort_order')->default(0);

            // Estado
            $table->string('status', 30)->default('unknown');
            $table->boolean('is_active')->default(true);

            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();

            $table->text('last_error')->nullable();

            // Configuración adicional
            $table->json('settings')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Índices
            $table->unique(['device_id', 'channel']);
            $table->index(['device_id', 'is_active']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cameras');
    }
};
