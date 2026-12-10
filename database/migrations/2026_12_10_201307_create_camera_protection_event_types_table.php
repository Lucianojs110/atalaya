<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('camera_protection_event_types', function (Blueprint $table) {

            $table->id();

            $table->foreignId('camera_protection_setting_id');

            $table->foreign(
                'camera_protection_setting_id',
                'cpet_setting_fk'
            )
                ->references('id')
                ->on('camera_protection_settings')
                ->cascadeOnDelete();

            $table->string('event_type', 50);

            $table->boolean('is_enabled')
                ->default(true);

            $table->boolean('notify')
                ->default(true);

            $table->boolean('trigger_siren')
                ->default(false);

            $table->boolean('trigger_recording')
                ->default(false);

            $table->unsignedInteger('cooldown_seconds')
                ->nullable();

            $table->timestamps();

            $table->unique(
                [
                    'camera_protection_setting_id',
                    'event_type',
                ],
                'cpet_setting_type_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_protection_event_types');
    }
};
