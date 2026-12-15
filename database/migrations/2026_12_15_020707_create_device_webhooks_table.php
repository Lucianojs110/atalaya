<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_webhooks', function (Blueprint $table) {

            $table->id();

            $table->foreignId('device_id')
                ->unique()
                ->constrained('devices')
                ->cascadeOnDelete();

            // Autenticación
            $table->string('token_hash', 64)->unique();
            $table->text('token');

            // Estado
            $table->boolean('is_active')->default(true);

            // Recepción
            $table->timestamp('last_received_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_error_at')->nullable();

            $table->string('last_ip', 45)->nullable();
            $table->text('last_error')->nullable();

            // Estadísticas
            $table->unsignedBigInteger('received_count')->default(0);
            $table->unsignedBigInteger('processed_count')->default(0);
            $table->unsignedBigInteger('failed_count')->default(0);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_webhooks');
    }
};
