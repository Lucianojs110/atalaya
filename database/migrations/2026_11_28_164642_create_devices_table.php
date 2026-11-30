<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();

            $table->foreignId('site_id')
                ->constrained('sites')
                ->restrictOnDelete();

            $table->foreignId('gateway_id')
                ->nullable()
                ->constrained('gateways')
                ->nullOnDelete();

            // Identificación
            $table->string('name');
            $table->string('type', 30);
            $table->string('brand', 50)->default('generic');
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('firmware_version')->nullable();

            // Conexión: direct, vpn, p2p
            $table->string('connection_type', 30)->default('direct');

            $table->string('host')->nullable();
            $table->string('local_ip', 45)->nullable();

            $table->unsignedSmallInteger('rtsp_port')->default(554);
            $table->unsignedSmallInteger('http_port')->default(80);
            $table->unsignedSmallInteger('https_port')->nullable();
            $table->unsignedSmallInteger('onvif_port')->nullable();
            $table->unsignedSmallInteger('sdk_port')->nullable();

            // Credenciales encriptadas
            $table->text('username')->nullable();
            $table->text('password')->nullable();

            // Conexión P2P
            $table->string('p2p_status', 30)
                ->default('disconnected');

            $table->unsignedSmallInteger('p2p_local_port')
                ->nullable()
                ->unique();

            $table->string('p2p_container_name')
                ->nullable()
                ->unique();

            $table->timestamp('p2p_connected_at')->nullable();
            $table->timestamp('p2p_last_checked_at')->nullable();

            $table->text('p2p_last_error')->nullable();

            // Capacidades
            $table->unsignedSmallInteger('channels_count')->default(1);

            $table->boolean('supports_onvif')->default(false);
            $table->boolean('supports_events')->default(false);
            $table->boolean('supports_playback')->default(false);

            $table->json('settings')->nullable();

            // Estado general del dispositivo
            $table->string('status', 30)->default('unknown');
            $table->boolean('is_active')->default(true);

            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();

            $table->text('last_error')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Índices
            $table->index(['site_id', 'is_active']);
            $table->index(['type', 'brand']);
            $table->index('status');
            $table->index('p2p_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
