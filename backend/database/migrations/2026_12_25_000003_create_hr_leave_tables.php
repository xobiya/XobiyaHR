<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hr_leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('code', 30);
            $table->string('name', 120);
            $table->boolean('is_paid')->default(true);
            $table->boolean('requires_allocation')->default(false);
            $table->boolean('allow_negative')->default(false);
            $table->unsignedTinyInteger('approval_levels')->default(1); // 1 or 2
            $table->string('request_unit', 10)->default('day'); // day, hour
            $table->boolean('include_public_holidays')->default(false);
            $table->decimal('max_days_per_request', 8, 2)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->unique(['company_id', 'name']);
        });

        Schema::create('hr_leave_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->foreignId('leave_type_id')->constrained('hr_leave_types')->onDelete('cascade');
            $table->string('allocation_type', 15)->default('add'); // set, add, accrual
            $table->decimal('days', 8, 2);
            $table->decimal('accrual_rate_per_month', 8, 2)->default(0);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->string('status', 20)->default('draft'); // draft, approved, rejected
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'employee_id', 'leave_type_id', 'status']);
        });

        Schema::create('hr_leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->foreignId('leave_type_id')->constrained('hr_leave_types')->onDelete('cascade');
            $table->date('date_from');
            $table->date('date_to');
            $table->decimal('duration_days', 8, 2)->default(0);
            $table->string('status', 25)->default('draft'); // draft, submitted, manager_approved, approved, rejected, cancelled
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('manager_reviewer_id')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('manager_approved_at')->nullable();
            $table->foreignId('final_reviewer_id')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'employee_id', 'status']);
            $table->index(['company_id', 'leave_type_id']);
            $table->index(['company_id', 'date_from', 'date_to']);
        });

        Schema::create('hr_leave_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->foreignId('leave_type_id')->constrained('hr_leave_types')->onDelete('cascade');
            $table->string('movement', 40); // allocation, request_deduction, request_restore, accrual, manual_adjustment
            $table->decimal('delta_days', 8, 2);
            $table->decimal('balance_after_days', 8, 2);
            $table->string('reference_type', 60)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'employee_id', 'leave_type_id']);
            $table->index(['company_id', 'reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        foreach (['hr_leave_ledger', 'hr_leave_requests', 'hr_leave_allocations', 'hr_leave_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
