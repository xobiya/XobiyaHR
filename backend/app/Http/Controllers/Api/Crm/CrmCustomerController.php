<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\ApiController;
use App\Models\ResPartner;
use App\Services\Crm\CrmAudit;
use App\Services\Crm\CrmPartnerService;
use Illuminate\Http\Request;

class CrmCustomerController extends ApiController
{
    public function __construct(private readonly CrmPartnerService $partnerService)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = ResPartner::query()
            ->where('company_id', $user->company_id)
            ->where('is_customer', true)
            ->with(['salesperson', 'parent'])
            ->withCount(['contacts', 'leads']);

        if ($request->filled('is_company')) {
            $query->where('is_company', filter_var($request->input('is_company'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $s = $request->input('search');
            $query->where(function ($q) use ($s): void {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%")
                    ->orWhere('industry', 'like', "%{$s}%");
            });
        }

        if ($request->filled('active')) {
            $query->where('active', filter_var($request->input('active'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 25)));

        return $this->success($query->orderBy('name')->paginate($perPage));
    }

    public function show(Request $request, ResPartner $customer)
    {
        if (! $request->user()->is_super_admin && (int) $customer->company_id !== (int) $request->user()->company_id) {
            return $this->error('Unauthorized', 403);
        }

        return $this->success([
            'customer' => $customer->load(['parent', 'salesperson']),
            'related' => $this->partnerService->relatedRecords($customer),
        ]);
    }

    public function related(Request $request, ResPartner $customer)
    {
        if (! $request->user()->is_super_admin && (int) $customer->company_id !== (int) $request->user()->company_id) {
            return $this->error('Unauthorized', 403);
        }

        return $this->success($this->partnerService->relatedRecords($customer));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:200',
            'is_company' => 'boolean',
            'parent_id' => 'nullable|exists:res_partners,id',
            'email' => 'nullable|email|max:200',
            'phone' => 'nullable|string|max:50',
            'industry' => 'nullable|string|max:100',
            'customer_category' => 'nullable|string|max:100',
            'function' => 'nullable|string|max:100',
            'website' => 'nullable|string|max:200',
            'currency_code' => 'nullable|string|max:10',
            'salesperson_id' => 'nullable|exists:users,id',
            'billing_address' => 'nullable|string|max:500',
            'shipping_address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'state_region' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'is_vendor' => 'boolean',
        ]);

        $isCompany = (bool) ($validated['is_company'] ?? true);
        if (! $request->boolean('allow_duplicate', false)) {
            $dup = $this->partnerService->findDuplicate(
                (int) $user->company_id,
                $validated['email'] ?? null,
                $validated['phone'] ?? null,
                $validated['name'],
                $isCompany
            );
            if ($dup) {
                return response()->json([
                    'success' => false,
                    'message' => 'A matching customer or contact already exists.',
                    'duplicate' => $dup,
                ], 422);
            }
        }

        $partner = ResPartner::create(array_merge($validated, [
            'company_id' => $user->company_id,
            'is_company' => $isCompany,
            'is_customer' => true,
            'type' => $isCompany ? 'customer' : 'contact',
            'active' => true,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]));

        \App\Services\Crm\CrmPartnerService::syncLegacyContact($partner);
        CrmAudit::log('customer_created', 'res_partner', $partner->id, null, CrmAudit::snapshot($partner), $user->id, $user->company_id);

        return $this->success($partner->load(['parent', 'salesperson']), 'Customer created', 201);
    }

    public function update(Request $request, ResPartner $customer)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $customer->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:200',
            'is_company' => 'sometimes|boolean',
            'parent_id' => 'nullable|exists:res_partners,id',
            'email' => 'nullable|email|max:200',
            'phone' => 'nullable|string|max:50',
            'industry' => 'nullable|string|max:100',
            'customer_category' => 'nullable|string|max:100',
            'function' => 'nullable|string|max:100',
            'website' => 'nullable|string|max:200',
            'currency_code' => 'nullable|string|max:10',
            'salesperson_id' => 'nullable|exists:users,id',
            'billing_address' => 'nullable|string|max:500',
            'shipping_address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:100',
            'state_region' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'active' => 'sometimes|boolean',
        ]);

        $before = CrmAudit::snapshot($customer);
        $customer->update(array_merge($validated, ['updated_by' => $user->id]));
        CrmAudit::log('customer_updated', 'res_partner', $customer->id, $before, CrmAudit::snapshot($customer), $user->id, $customer->company_id);

        return $this->success($customer->fresh(['parent', 'salesperson']));
    }

    public function destroy(Request $request, ResPartner $customer)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $customer->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $before = CrmAudit::snapshot($customer);
        $customer->delete();
        CrmAudit::log('customer_deleted', 'res_partner', $customer->id, $before, null, $user->id, $customer->company_id);

        return $this->success(['deleted' => true]);
    }
}
