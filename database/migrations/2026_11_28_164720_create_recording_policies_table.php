<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recording_policies', function (Blueprint $table) {
            $table->id();

            $table->foreignId('camera_id')
                ->unique()
                ->constrained('cameras')
                ->restrictOnDelete();

            $table->foreignId('camera_stream_id')
                ->nullable()
                ->constrained('camera_streams')
                ->nullOnDelete();

            $table->foreignId('storage_location_id')
                ->nullable()
                ->constrained('storage_locations')
                ->restrictOnDelete();

            // Modalidad de grabación
            $table->string('mode', 30)->default('disabled');

            // Motor de grabación
            $table->string('engine', 30)->default('mediamtx');

            // Retención
            $table->unsignedSmallInteger('retention_days')->default(7);

            // Segmentación
            $table->unsignedInteger('segment_duration_seconds')
                ->default(300);

            $table->string('container', 20)->default('fmp4');

            // Grabación por eventos
            $table->unsignedSmallInteger('pre_event_seconds')
                ->default(5);

            $table->unsignedSmallInteger('post_event_seconds')
                ->default(30);

            $table->json('event_types')->nullable();

            // Horarios de grabación
            $table->json('schedule')->nullable();

            // Audio
            $table->boolean('record_audio')->default(false);

            // Estado
            $table->boolean('is_active')->default(true);

            $table->json('settings')->nullable();

            $table->timestamps();

            $table->index(['mode', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recording_policies');
    }
};
