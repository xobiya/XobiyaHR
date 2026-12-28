<?php

namespace Tests\Feature\Hr;

use App\Models\Company;
use App\Models\Hr\HrEmployee;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Shared fixtures for HR feature tests.
 * Uses RefreshDatabase against the in-memory SQLite connection configured in phpunit.xml.
 */
abstract class HrTestCase extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    protected Company $company;

    protected User $admin;

    /**
     * Run the full migration set except unrelated CRM schema repair and seed
     * migrations. Those depend on schema produced by the excluded repair
     * migration (e.g. crm_stages.probability), and the HR suite must not
     * depend on CRM data.
     */
    protected function migrateFreshUsing(): array
    {
        $paths = array_values(array_map(
            static fn (string $path): string => 'database/migrations/'.basename($path),
            array_filter(
                glob(database_path('migrations/*.php')) ?: [],
                static fn (string $path): bool => ! str_contains(basename($path), 'repair_crm_leads_schema')
                    && ! str_contains(basename($path), 'seed_crm_configuration')
            )
        ));

        return [
            '--drop-views' => false,
            '--drop-types' => false,
            '--seed' => false,
            '--path' => $paths,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::firstOrCreate(
            ['code' => 'XOBIYA'],
            ['name' => 'Xobiya Default Company', 'currency_code' => 'ETB', 'is_active' => true]
        );
        $this->admin = $this->makeUser('admin@xobiya.test', 'admin', $this->company->id, true);
    }

    /**
     * Create a user with a Sanctum token for API authentication.
     */
    protected function makeUser(string $email, string $role = 'employee', ?int $companyId = null, bool $superAdmin = false): User
    {
        $user = User::create([
            'name' => ucfirst($role).' User',
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => $role,
            'company_id' => $companyId ?? $this->company->id,
            'is_super_admin' => $superAdmin,
            'status' => 'active',
        ]);
        $user->token = $user->createToken('test-token')->plainTextToken;

        return $user;
    }

    /**
     * Act as the given user using a real Sanctum bearer token.
     */
    protected function actingAsUser(User $user): static
    {
        // Sanctum checks the web guard before bearer tokens; clear cached guards
        // so switching identities within one test does not reuse the prior user.
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$user->token);

        return $this;
    }

    /**
     * Create a minimal employee record with unique defaults.
     */
    protected function makeEmployee(?User $user = null, array $attributes = [], ?int $companyId = null): HrEmployee
    {
        static $seq = 0;
        $seq++;
        $cid = $companyId ?? $this->company->id;

        return HrEmployee::withoutGlobalScopes()->create(array_merge([
            'company_id' => $cid,
            'user_id' => $user?->id,
            'employee_code' => 'EMP-'.$cid.'-'.$seq,
            'first_name' => 'Test',
            'last_name' => 'Employee '.$seq,
            'work_email' => 'emp'.$cid.$seq.'@xobiya.test',
            'employment_status' => 'onboarding',
        ], $attributes));
    }

    /**
     * Assert a JSON response reports a workflow/validation error.
     */
    protected function assertWorkflowError($response, int $status = 422): void
    {
        $response->assertStatus($status)->assertJsonPath('success', false);
    }
}
