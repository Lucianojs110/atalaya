<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('camera_protection_settings', function (Blueprint $table) {

            $table->id();

            $table->foreignId('camera_id')
                ->unique()
                ->constrained('cameras')
                ->cascadeOnDelete();

            // Activación general de protección
            $table->boolean('is_enabled')
                ->default(false);

            // Modalidad: always / scheduled
            $table->string('mode', 20)
                ->default('always');

            // Suspensión temporal de protección
            $table->timestamp('paused_until')
                ->nullable();

            // Tiempo mínimo entre alertas del mismo tipo
            $table->unsignedInteger('cooldown_seconds')
                ->default(60);

            // Adjuntar captura en las notificaciones
            $table->boolean('include_snapshot')
                ->default(true);

            // Incluir enlace al video del evento
            $table->boolean('include_clip')
                ->default(true);

            // Activar sirena automáticamente
            $table->boolean('auto_siren')
                ->default(false);

            // Duración de la sirena
            $table->unsignedInteger('siren_duration_seconds')
                ->default(30);

            // Última modificación realizada por
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index('is_enabled');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_protection_settings');
    }
};
