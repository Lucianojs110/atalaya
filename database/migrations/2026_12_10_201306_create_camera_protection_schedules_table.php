<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('camera_protection_schedules', function (Blueprint $table) {

            $table->id();

            $table->foreignId('camera_protection_setting_id')
                ->constrained('camera_protection_settings')
                ->cascadeOnDelete();

            // 1 = lunes, 7 = domingo
            $table->unsignedTinyInteger('day_of_week');

            $table->time('start_time');

            $table->time('end_time');

            $table->boolean('is_active')
                ->default(true);

            $table->timestamps();

            $table->index(
                [
                    'camera_protection_setting_id',
                    'day_of_week',
                    'is_active',
                ],
                'cps_schedule_lookup_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_protection_schedules');
    }
};
