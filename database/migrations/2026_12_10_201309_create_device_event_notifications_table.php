<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_event_notifications', function (Blueprint $table) {

            $table->id();

            $table->foreignId('device_event_id');

            $table->foreign('device_event_id', 'den_event_fk')
                ->references('id')
                ->on('device_events')
                ->cascadeOnDelete();

            $table->foreignId('camera_protection_recipient_id')
                ->nullable();

            $table->foreign(
                'camera_protection_recipient_id',
                'den_recipient_fk'
            )
                ->references('id')
                ->on('camera_protection_recipients')
                ->nullOnDelete();

            $table->foreignId('user_id')
                ->nullable();

            $table->foreign('user_id', 'den_user_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->uuid('uuid')
                ->unique();

            $table->string('channel', 30);

            $table->string('destination', 500)
                ->nullable();

            $table->string('subject')
                ->nullable();

            $table->text('message')
                ->nullable();

            $table->string('snapshot_path')
                ->nullable();

            $table->string('status', 20)
                ->default('pending');

            $table->unsignedInteger('attempts')
                ->default(0);

            $table->timestamp('last_attempt_at')
                ->nullable();

            $table->timestamp('next_attempt_at')
                ->nullable();

            $table->timestamp('sent_at')
                ->nullable();

            $table->timestamp('failed_at')
                ->nullable();

            $table->text('last_error')
                ->nullable();

            $table->string('provider_message_id')
                ->nullable();

            $table->json('metadata')
                ->nullable();

            $table->timestamps();

            $table->index(
                ['status', 'next_attempt_at'],
                'den_status_retry_idx'
            );

            $table->index(
                ['device_event_id', 'channel'],
                'den_event_channel_idx'
            );

            $table->unique(
                [
                    'device_event_id',
                    'camera_protection_recipient_id',
                ],
                'den_event_recipient_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_event_notifications');
    }
};
