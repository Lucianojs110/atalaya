<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recording_jobs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('camera_id')
                ->constrained('cameras')
                ->restrictOnDelete();

            $table->foreignId('camera_stream_id')
                ->constrained('camera_streams')
                ->restrictOnDelete();

            $table->foreignId('recording_policy_id')
                ->nullable()
                ->constrained('recording_policies')
                ->nullOnDelete();

            $table->foreignId('storage_location_id')
                ->constrained('storage_locations')
                ->restrictOnDelete();

            $table->foreignId('device_event_id')
                ->nullable()
                ->constrained('device_events')
                ->nullOnDelete();

            $table->foreignId('requested_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Identificación
            $table->uuid('uuid')->unique();

            $table->string('type', 30)->default('continuous');
            $table->string('engine', 30)->default('mediamtx');

            // Identificación del proceso
            $table->unsignedBigInteger('process_id')->nullable();
            $table->string('worker_name')->nullable();
            $table->string('engine_reference')->nullable();

            // Estado
            $table->string('status', 30)->default('pending');

            // Programación
            $table->timestamp('scheduled_at')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();

            $table->timestamp('stop_requested_at')->nullable();

            // Monitoreo
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamp('last_segment_at')->nullable();

            // Estadísticas
            $table->unsignedInteger('segments_count')->default(0);
            $table->unsignedBigInteger('total_bytes')->default(0);

            // Reintentos
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(3);

            $table->timestamp('next_retry_at')->nullable();

            // Errores
            $table->text('last_error')->nullable();
            $table->string('log_path')->nullable();

            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index(['camera_id', 'status']);
            $table->index(['status', 'scheduled_at']);
            $table->index(['status', 'last_heartbeat_at']);
            $table->index(['status', 'next_retry_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recording_jobs');
    }
};
