<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateways', function (Blueprint $table) {
            $table->id();

            $table->foreignId('site_id')
                ->constrained('sites')
                ->restrictOnDelete();

            // Identificación
            $table->string('name');
            $table->string('type', 30)->default('wireguard');
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable();

            // Configuración de red
            $table->string('vpn_ip', 45)->nullable();
            $table->string('local_subnet', 50)->nullable();
            $table->string('virtual_subnet', 50)->nullable();

            // WireGuard
            $table->string('public_key')->nullable();
            $table->string('endpoint')->nullable();

            // Configuración adicional
            $table->json('settings')->nullable();

            // Estado
            $table->string('status', 30)->default('unknown');
            $table->boolean('is_active')->default(true);

            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_handshake_at')->nullable();

            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['site_id', 'is_active']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateways');
    }
};
