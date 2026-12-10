<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('camera_protection_recipients', function (Blueprint $table) {

            $table->id();

            $table->foreignId('camera_protection_setting_id');

            $table->foreign(
                'camera_protection_setting_id',
                'cpr_setting_fk'
            )
                ->references('id')
                ->on('camera_protection_settings')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->nullable();

            $table->foreign('user_id', 'cpr_user_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->string('name', 150)
                ->nullable();

            $table->string('channel', 30);

            $table->string('destination', 500)
                ->nullable();

            $table->boolean('is_active')
                ->default(true);

            $table->json('settings')
                ->nullable();

            $table->timestamps();

            $table->index(
                [
                    'camera_protection_setting_id',
                    'is_active',
                ],
                'cpr_setting_active_idx'
            );

            $table->index('channel');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_protection_recipients');
    }
};
