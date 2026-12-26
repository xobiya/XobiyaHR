<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hr_attendance_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('name', 120);
            $table->unsignedInteger('grace_minutes')->default(0);
            $table->unsignedInteger('early_departure_grace_minutes')->default(0);
            $table->boolean('overtime_enabled')->default(true);
            $table->unsignedInteger('overtime_min_minutes')->default(30);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('hr_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->date('attendance_date');
            $table->dateTime('check_in');
            $table->dateTime('check_out')->nullable();
            $table->unsignedInteger('worked_minutes')->default(0);
            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedInteger('early_departure_minutes')->default(0);
            $table->unsignedInteger('overtime_minutes')->default(0);
            $table->string('source', 30)->default('manual'); // manual, biometric, kiosk, import
            $table->string('status', 25)->default('open'); // open, closed, missing_checkout, anomaly
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'attendance_date']);
            $table->index(['company_id', 'attendance_date']);
            $table->index(['company_id', 'employee_id', 'attendance_date']);
        });

        Schema::create('hr_attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('attendance_id')->constrained('hr_attendances')->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->dateTime('proposed_check_in')->nullable();
            $table->dateTime('proposed_check_out')->nullable();
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->foreignId('requested_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });

        Schema::create('hr_overtime_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->foreignId('attendance_id')->nullable()->constrained('hr_attendances')->onDelete('set null');
            $table->date('work_date');
            $table->unsignedInteger('minutes');
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->boolean('include_in_payroll')->default(true);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'employee_id', 'work_date']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('hr_attendance_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('name', 120);
            $table->string('device_code', 80);
            $table->string('token_hash', 64);
            $table->boolean('active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'device_code']);
            $table->unique('token_hash');
        });
    }

    public function down(): void
    {
        foreach ([
            'hr_attendance_devices', 'hr_overtime_records', 'hr_attendance_corrections',
            'hr_attendances', 'hr_attendance_policies',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
