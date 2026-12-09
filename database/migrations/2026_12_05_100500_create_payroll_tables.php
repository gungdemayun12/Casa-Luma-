<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('base_salary')->default(0);
            $table->unsignedBigInteger('fixed_allowance')->default(0);
            $table->date('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'effective_from']);
        });

        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('hours_per_day')->default(8);
            $table->decimal('late_factor', 5, 2)->default(1.00);
            $table->decimal('overtime_weekday_factor', 5, 2)->default(1.50);
            $table->decimal('overtime_holiday_factor', 5, 2)->default(2.00);
            $table->decimal('overtime_day_off_factor', 5, 2)->default(2.00);
            $table->unsignedInteger('rounding')->default(100);
            $table->unsignedBigInteger('attendance_allowance')->default(0);
            $table->unsignedSmallInteger('late_threshold_minutes')->default(10);
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7);
            $table->string('status', 16)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('total_gross')->default(0);
            $table->unsignedBigInteger('total_deductions')->default(0);
            $table->unsignedBigInteger('total_net')->default(0);
            $table->unsignedSmallInteger('revision')->default(1);
            $table->foreignId('parent_id')->nullable()->constrained('payroll_runs')->nullOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();
            $table->index(['period', 'status']);
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->json('attendance_snapshot')->nullable();
            $table->json('salary_snapshot')->nullable();
            $table->unsignedBigInteger('gross');
            $table->unsignedBigInteger('deductions');
            $table->unsignedBigInteger('net');
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
        });

        Schema::create('payroll_item_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_item_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->string('category', 48);
            $table->string('label');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->unsignedBigInteger('rate')->default(0);
            $table->bigInteger('amount');
            $table->string('origin', 32)->default('formula');
            $table->boolean('is_manual')->default(false);
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_item_lines');
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('payroll_settings');
        Schema::dropIfExists('employee_salaries');
    }
};
