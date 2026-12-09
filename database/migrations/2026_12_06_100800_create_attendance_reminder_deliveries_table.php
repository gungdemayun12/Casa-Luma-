<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_reminder_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->dateTime('shift_starts_at');
            $table->dateTime('sent_at');
            $table->unique(['schedule_id', 'employee_id', 'shift_starts_at'], 'attendance_reminder_delivery_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_reminder_deliveries');
    }
};
