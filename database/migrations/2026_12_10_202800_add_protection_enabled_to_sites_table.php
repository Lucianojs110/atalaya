<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {

            $table->boolean('protection_enabled')
                ->default(true)
                ->after('is_active');

            $table->timestamp('protection_paused_until')
                ->nullable();

            $table->foreignId('protection_updated_by')
                ->nullable();

            $table->foreign(
                'protection_updated_by',
                'sites_protection_user_fk'
            )
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {

            $table->dropForeign('sites_protection_user_fk');

            $table->dropColumn([
                'protection_enabled',
                'protection_paused_until',
                'protection_updated_by',
            ]);
        });
    }
};
