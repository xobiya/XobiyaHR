<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hr_departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->unsignedBigInteger('parent_id')->nullable()->index();
            $table->unsignedBigInteger('manager_id')->nullable()->index();
            $table->string('name', 150);
            $table->string('code', 40);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'parent_id']);
        });

        Schema::create('hr_job_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('department_id')->nullable()->constrained('hr_departments')->onDelete('set null');
            $table->unsignedBigInteger('reports_to_id')->nullable()->index();
            $table->unsignedBigInteger('manager_id')->nullable()->index();
            $table->string('title', 150);
            $table->string('code', 40);
            $table->string('grade', 40)->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('budgeted_seats')->default(1);
            $table->unsignedInteger('no_of_recruitment')->default(0);
            $table->string('status', 20)->default('open'); // open, on_hold, closed
            $table->boolean('active')->default(true);
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['company_id', 'department_id', 'status']);
        });

        Schema::create('hr_work_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('name', 120);
            $table->decimal('hours_per_day', 5, 2)->default(8.00);
            $table->json('working_days')->nullable(); // [1,2,3,4,5] (ISO weekday)
            $table->time('start_time')->default('08:30');
            $table->time('end_time')->default('17:30');
            $table->boolean('is_default')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('hr_public_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('name', 150);
            $table->date('holiday_date');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'holiday_date']);
        });

        Schema::create('hr_employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->string('employee_code', 40);
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('work_email', 200)->nullable();
            $table->string('personal_email', 200)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('emergency_contact_name', 150)->nullable();
            $table->string('emergency_contact_phone', 50)->nullable();
            $table->string('emergency_contact_relation', 60)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('nationality', 80)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('work_location', 150)->nullable();
            $table->foreignId('department_id')->nullable()->constrained('hr_departments')->onDelete('set null');
            $table->foreignId('job_position_id')->nullable()->constrained('hr_job_positions')->onDelete('set null');
            $table->unsignedBigInteger('reports_to_id')->nullable()->index();
            $table->unsignedBigInteger('manager_id')->nullable()->index();
            $table->foreignId('schedule_id')->nullable()->constrained('hr_work_schedules')->onDelete('set null');
            $table->string('employment_status', 25)->default('onboarding'); // onboarding, active, on_leave, suspended, offboarding, terminated
            $table->string('employee_type', 30)->default('employee'); // employee, contractor, intern, trainee
            $table->date('hire_date')->nullable();
            $table->date('departure_date')->nullable();
            $table->string('departure_reason', 200)->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->unique(['company_id', 'employee_code']);
            $table->unique(['company_id', 'user_id']);
            $table->unique(['company_id', 'work_email']);
            $table->index(['company_id', 'department_id', 'employment_status']);
            $table->index(['company_id', 'job_position_id']);
            $table->index(['company_id', 'employment_status']);
        });

        Schema::create('hr_employee_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->string('change_type', 50);
            $table->string('field_name', 80)->nullable();
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->date('effective_date')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'employee_id', 'created_at']);
        });

        Schema::create('hr_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('category', 100)->default('General');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'category']);
        });

        Schema::create('hr_employee_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->foreignId('skill_id')->constrained('hr_skills')->onDelete('cascade');
            $table->unsignedTinyInteger('proficiency_level')->default(1); // 1-5
            $table->decimal('validated_years', 4, 1)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'skill_id']);
        });

        Schema::create('hr_certifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('employee_id')->constrained('hr_employees')->onDelete('cascade');
            $table->foreignId('skill_id')->nullable()->constrained('hr_skills')->onDelete('set null');
            $table->string('name', 150);
            $table->string('issuing_body', 150)->nullable();
            $table->string('credential_id', 100)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->foreignId('attachment_id')->nullable()->constrained('hr_attachments')->onDelete('set null');
            $table->timestamps();
            $table->index(['company_id', 'employee_id']);
            $table->index(['company_id', 'expires_on']);
        });
    }

    public function down(): void
    {
        foreach ([
            'hr_certifications', 'hr_employee_skills', 'hr_skills', 'hr_employee_history',
            'hr_employees', 'hr_public_holidays', 'hr_work_schedules', 'hr_job_positions', 'hr_departments',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
