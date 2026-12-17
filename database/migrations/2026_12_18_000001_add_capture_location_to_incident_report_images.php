<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incident_report_images', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('captured_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('incident_report_images', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'captured_at']);
        });
    }
};
