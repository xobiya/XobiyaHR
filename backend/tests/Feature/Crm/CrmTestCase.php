<?php

namespace Tests\Feature\Crm;

use App\Models\Company;
use App\Models\CrmLead;
use App\Models\CrmLostReason;
use App\Models\CrmStage;
use App\Models\CrmTeam;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Shared fixtures for CRM feature tests (in-memory SQLite + Sanctum tokens). */
abstract class CrmTestCase extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    protected Company $company;

    protected Company $otherCompany;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::firstOrCreate(
            ['code' => 'XOBIYA'],
            ['name' => 'Xobiya Default Company', 'currency_code' => 'ETB', 'is_active' => true]
        );
        $this->otherCompany = Company::firstOrCreate(
            ['code' => 'OTHER'],
            ['name' => 'Other Company', 'currency_code' => 'USD', 'is_active' => true]
        );
        $this->admin = $this->makeUser('crm-admin@xobiya.test', 'crm_admin', $this->company->id, true);
    }

    protected function makeUser(string $email, string $role = 'salesperson', ?int $companyId = null, bool $superAdmin = false): User
    {
        $user = User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)).' User',
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => $role,
            'company_id' => $companyId ?? $this->company->id,
            'is_super_admin' => $superAdmin,
            'status' => 'active',
        ]);
        $user->token = $user->createToken('crm-test-token')->plainTextToken;

        return $user;
    }

    protected function actingAsUser(User $user): static
    {
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$user->token);

        return $this;
    }

    protected function stage(string $name): CrmStage
    {
        return CrmStage::withoutGlobalScopes()
            ->where('company_id', $this->company->id)
            ->where('name', $name)
            ->firstOrFail();
    }

    protected function lostReason(string $name = 'Price / Budget'): CrmLostReason
    {
        return CrmLostReason::withoutGlobalScopes()
            ->where('company_id', $this->company->id)
            ->where('name', $name)
            ->firstOrFail();
    }

    protected function makeLead(array $attributes = [], ?User $actor = null): CrmLead
    {
        static $seq = 0;
        $seq++;

        return CrmLead::withoutGlobalScopes()->create(array_merge([
            'company_id' => $this->company->id,
            'name' => 'Lead '.$seq,
            'type' => 'lead',
            'status' => 'new',
            'user_id' => $actor?->id,
            'expected_revenue' => 10000,
            'probability' => 10,
            'weighted_revenue' => 1000,
            'active' => true,
        ], $attributes));
    }

    protected function makeTeam(array $attributes = []): CrmTeam
    {
        static $seq = 0;
        $seq++;

        return CrmTeam::withoutGlobalScopes()->create(array_merge([
            'company_id' => $this->company->id,
            'name' => 'Team '.$seq,
            'active' => true,
        ], $attributes));
    }
}
