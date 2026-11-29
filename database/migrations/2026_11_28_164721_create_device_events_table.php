<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('device_id')
                ->constrained('devices')
                ->restrictOnDelete();

            $table->foreignId('camera_id')
                ->nullable()
                ->constrained('cameras')
                ->nullOnDelete();

            // Identificación
            $table->uuid('uuid')->unique();

            $table->string('external_event_id')->nullable();

            // Clasificación
            $table->string('type', 50);
            $table->string('source', 30)->default('device');
            $table->string('severity', 20)->default('info');

            $table->string('title')->nullable();
            $table->text('description')->nullable();

            // Período del evento
            $table->timestamp('started_at', 3);
            $table->timestamp('ended_at', 3)->nullable();

            $table->timestamp('received_at', 3)->useCurrent();

            // Evidencia
            $table->string('snapshot_path')->nullable();

            // Estado
            $table->string('status', 30)->default('active');

            // Revisión
            $table->foreignId('acknowledged_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('acknowledged_at')->nullable();

            // Datos originales del dispositivo
            $table->json('payload')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index(['device_id', 'started_at']);
            $table->index(['camera_id', 'started_at']);
            $table->index(['type', 'started_at']);
            $table->index(['status', 'started_at']);

            $table->index(['device_id', 'external_event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_events');
    }
};