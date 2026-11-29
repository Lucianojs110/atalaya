<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('camera_streams', function (Blueprint $table) {
            $table->id();

            $table->foreignId('camera_id')
                ->constrained('cameras')
                ->restrictOnDelete();

            // Identificación
            $table->string('name');
            $table->string('type', 30)->default('main');

            // Conexión
            $table->string('protocol', 20)->default('rtsp');
            $table->text('stream_path')->nullable();
            $table->text('custom_url')->nullable();

            $table->string('transport', 20)->default('tcp');

            // Características del video
            $table->string('video_codec', 30)->nullable();
            $table->string('audio_codec', 30)->nullable();

            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();

            $table->decimal('fps', 6, 2)->nullable();

            $table->unsignedInteger('bitrate_kbps')->nullable();

            $table->boolean('has_audio')->default(false);

            // Uso del stream
            $table->boolean('is_default_live')->default(false);
            $table->boolean('is_default_recording')->default(false);

            // Integración con MediaMTX
            $table->string('mediamtx_path')->nullable()->unique();

            // Estado
            $table->string('status', 30)->default('unknown');
            $table->boolean('is_active')->default(true);

            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();

            $table->text('last_error')->nullable();

            $table->json('settings')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Índices
            $table->unique(['camera_id', 'type']);
            $table->index(['camera_id', 'is_active']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_streams');
    }
};
