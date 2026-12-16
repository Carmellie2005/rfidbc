<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patrol_logs', function (Blueprint $table) {
            $table->dateTime('superseded_at')->nullable();
            $table->dateTime('device_saved_at')->nullable();
            $table->dateTime('synced_at')->nullable();
            $table->char('sync_digest', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('patrol_logs', function (Blueprint $table) {
            $table->dropColumn(['superseded_at', 'device_saved_at', 'synced_at', 'sync_digest']);
        });
    }
};
