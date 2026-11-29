<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_health_checks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('device_id')
                ->constrained('devices')
                ->cascadeOnDelete();

            // Tipo de comprobación
            $table->string('check_type', 30)->default('rtsp');

            // Resultado
            $table->string('status', 30);
            $table->boolean('is_reachable')->default(false);

            // Tiempo de respuesta
            $table->unsignedInteger('response_time_ms')->nullable();

            // Información del error
            $table->string('error_code', 100)->nullable();
            $table->text('error_message')->nullable();

            // Datos adicionales
            $table->json('details')->nullable();

            $table->timestamp('checked_at')->useCurrent();

            // Índices
            $table->index(['device_id', 'checked_at']);
            $table->index(['status', 'checked_at']);
            $table->index('checked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_health_checks');
    }
};
