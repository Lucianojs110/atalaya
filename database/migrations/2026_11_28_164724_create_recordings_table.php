<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recordings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('camera_id')
                ->constrained('cameras')
                ->restrictOnDelete();

            $table->foreignId('camera_stream_id')
                ->nullable()
                ->constrained('camera_streams')
                ->nullOnDelete();

            $table->foreignId('storage_location_id')
                ->constrained('storage_locations')
                ->restrictOnDelete();

            $table->foreignId('recording_policy_id')
                ->nullable()
                ->constrained('recording_policies')
                ->nullOnDelete();

            // Trabajo que generó la grabación
            $table->foreignId('recording_job_id')
                ->nullable();

            $table->foreign('recording_job_id', 'recordings_job_fk')
                ->references('id')
                ->on('recording_jobs')
                ->nullOnDelete();

            // Identificación
            $table->uuid('uuid')->unique();

            $table->string('type', 30)->default('continuous');
            $table->string('engine', 30)->default('mediamtx');

            // Período de grabación
            $table->timestamp('started_at', 3);
            $table->timestamp('ended_at', 3)->nullable();

            $table->unsignedBigInteger('duration_ms')->nullable();

            // Archivo
            $table->string('file_path', 1024);
            $table->string('file_name');
            $table->string('container', 20)->default('fmp4');

            $table->unsignedBigInteger('size_bytes')->default(0);

            $table->string('checksum', 128)->nullable();

            // Características del video
            $table->string('video_codec', 30)->nullable();
            $table->string('audio_codec', 30)->nullable();

            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();

            $table->decimal('fps', 6, 2)->nullable();

            $table->boolean('has_audio')->default(false);

            // Imagen de referencia
            $table->string('thumbnail_path')->nullable();

            // Estado
            $table->string('status', 30)->default('recording');

            // Retención
            $table->timestamp('expires_at')->nullable();

            $table->boolean('is_protected')->default(false);

            $table->timestamp('deleted_at')->nullable();

            // Información adicional
            $table->text('error_message')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamps();

            // Índices para reproducción y búsquedas
            $table->index(['camera_id', 'started_at']);
            $table->index(['camera_id', 'ended_at']);
            $table->index(['camera_id', 'status', 'started_at']);

            $table->index(['status', 'expires_at']);
            $table->index(['storage_location_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recordings');
    }
};
