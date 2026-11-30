<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {

            $table->boolean('p2p_desired_connected')
                ->default(false)
                ->after('p2p_status');

            $table->index(
                ['connection_type', 'p2p_desired_connected'],
                'devices_p2p_desired_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {

            $table->dropIndex('devices_p2p_desired_index');

            $table->dropColumn('p2p_desired_connected');
        });
    }
};
