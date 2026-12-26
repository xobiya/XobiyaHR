<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extend the minimal HR-foundation res_partners table into an Odoo-style
 * shared customer/contact hierarchy with addresses and duplicate-detection keys.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('res_partners', function (Blueprint $table): void {
            $table->foreignId('parent_id')->nullable()->constrained('res_partners')->nullOnDelete();
            $table->boolean('is_company')->default(false);
            $table->string('contact_type', 20)->default('individual'); // company | individual
            $table->boolean('is_customer')->default(true);
            $table->boolean('is_vendor')->default(false);
            $table->string('email_normalized', 200)->nullable();
            $table->string('phone_normalized', 50)->nullable();
            $table->string('name_normalized', 200)->nullable();
            $table->string('industry', 100)->nullable();
            $table->string('customer_category', 100)->nullable();
            $table->string('function', 100)->nullable();
            $table->string('website', 200)->nullable();
            $table->string('currency_code', 10)->default('ETB');
            $table->foreignId('salesperson_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state_region', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('country', 100)->default('Ethiopia');
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->softDeletes();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['company_id', 'is_company']);
            $table->index(['company_id', 'parent_id']);
            $table->index(['company_id', 'email_normalized']);
            $table->index(['company_id', 'phone_normalized']);
            $table->index(['company_id', 'name_normalized']);
            $table->index(['company_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::table('res_partners', function (Blueprint $table): void {
            foreach ([
                ['company_id', 'is_company'], ['company_id', 'parent_id'],
                ['company_id', 'email_normalized'], ['company_id', 'phone_normalized'],
                ['company_id', 'name_normalized'], ['company_id', 'active'],
            ] as $index) {
                $table->dropIndex($index);
            }
            $table->dropConstrainedForeignId('parent_id');
            $table->dropConstrainedForeignId('salesperson_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropSoftDeletes();
            $table->dropColumn([
                'is_company', 'contact_type', 'is_customer', 'is_vendor',
                'email_normalized', 'phone_normalized', 'name_normalized',
                'industry', 'customer_category', 'function', 'website',
                'currency_code', 'billing_address', 'shipping_address',
                'city', 'state_region', 'postal_code', 'country', 'notes', 'active',
            ]);
        });
    }
};
