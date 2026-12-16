<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_reports', function (Blueprint $table) {
            $table->id();
            $table->date('duty_date')->unique();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('generated_at');
            $table->json('snapshot');
            $table->text('remarks')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approver_name')->nullable();
            $table->dateTime('approved_at')->nullable()->index();
            // Keep the exact PDF with its snapshot, off the public uploads disk.
            $table->longText('pdf_base64');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_reports');
    }
};
