<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('code', 40)->unique();
            $table->string('currency_code', 10)->default('ETB');
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        // Minimal partner table required by existing CRM foreign keys.
        Schema::create('res_partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->string('name', 200);
            $table->string('email', 200)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('type', 30)->default('contact');
            $table->timestamps();
            $table->index(['company_id', 'type']);
        });

        if (! Schema::hasColumn('users', 'company_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('company_id')->nullable()->after('role')->constrained()->onDelete('set null');
                $table->boolean('is_super_admin')->default(false)->after('company_id');
                $table->string('status', 20)->default('active')->after('is_super_admin');
            });
        }

        $defaultCompanyId = DB::table('companies')->insertGetId([
            'name' => 'Xobiya Default Company',
            'code' => 'XOBIYA',
            'currency_code' => 'ETB',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('users')->whereNull('company_id')->update(['company_id' => $defaultCompanyId]);
        DB::table('users')->where('role', 'admin')->update(['is_super_admin' => true]);

        Schema::create('hr_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('set null');
            $table->string('action', 80);
            $table->string('entity_type', 80);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'entity_type', 'entity_id']);
            $table->index(['company_id', 'created_at']);
            $table->index(['company_id', 'action']);
        });

        Schema::create('hr_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('cascade');
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->string('type', 50)->default('info');
            $table->string('entity_type', 80)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'user_id', 'read_at']);
        });

        Schema::create('hr_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->onDelete('cascade');
            $table->unsignedBigInteger('employee_id')->nullable()->index();
            $table->string('category', 30); // document, cv, receipt, contract
            $table->string('original_name', 255);
            $table->string('stored_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedInteger('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->onDelete('set null');
            $table->boolean('is_confidential')->default(false);
            $table->softDeletes();
            $table->timestamps();
            $table->index(['company_id', 'category']);
            $table->index(['company_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_attachments');
        Schema::dropIfExists('hr_notifications');
        Schema::dropIfExists('hr_audit_logs');

        if (Schema::hasColumn('users', 'company_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropConstrainedForeignId('company_id');
                $table->dropColumn(['is_super_admin', 'status']);
            });
        }

        Schema::dropIfExists('res_partners');
        Schema::dropIfExists('companies');
    }
};
