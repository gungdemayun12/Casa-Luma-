<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('platform', 32)->default('web');
            $table->string('token_hash', 64);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'revoked_at']);
        });

        Schema::create('attendance_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->string('status', 24)->default('day_off');
            $table->timestamp('first_in_at')->nullable();
            $table->timestamp('last_out_at')->nullable();
            $table->integer('late_minutes')->default(0);
            $table->integer('early_leave_minutes')->default(0);
            $table->integer('worked_minutes')->default(0);
            $table->integer('overtime_minutes')->default(0);
            $table->integer('break_minutes')->default(0);
            $table->string('trust_level', 16)->default('verified');
            $table->json('flags')->nullable();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
            $table->index(['work_date', 'status']);
        });

        Schema::create('attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attendance_day_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 8);
            $table->timestamp('punched_at');
            $table->date('work_date')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->string('selfie_path')->nullable();
            $table->string('selfie_hash', 64)->nullable();
            $table->string('qr_token_hash', 64)->nullable();
            $table->integer('clock_skew_seconds')->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->string('signature', 191)->nullable();
            $table->json('risk_flags')->nullable();
            $table->string('trust_level', 16)->default('verified');
            $table->string('status', 16)->default('accepted');
            $table->string('rejection_code', 48)->nullable();
            $table->uuid('idempotency_key')->unique();
            $table->string('payload_hash', 64)->nullable();
            $table->string('source', 16)->default('pwa');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'punched_at']);
            $table->index(['attendance_day_id', 'type']);
        });

        Schema::create('location_proof_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_location_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('signature', 191);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['work_location_id', 'expires_at']);
        });

        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->string('type', 32);
            $table->timestamp('requested_in_at')->nullable();
            $table->timestamp('requested_out_at')->nullable();
            $table->text('reason');
            $table->string('attachment_path')->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_note')->nullable();
            $table->json('original_snapshot')->nullable();
            $table->json('adjusted_snapshot')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'work_date']);
            $table->index('status');
        });

        Schema::create('attendance_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_day_id')->constrained()->cascadeOnDelete();
            $table->foreignId('correction_id')->nullable()->constrained('attendance_corrections')->nullOnDelete();
            $table->string('field', 48);
            $table->text('before_value')->nullable();
            $table->text('after_value')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_adjustments');
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('location_proof_tokens');
        Schema::dropIfExists('attendance_punches');
        Schema::dropIfExists('attendance_days');
        Schema::dropIfExists('devices');
    }
};
