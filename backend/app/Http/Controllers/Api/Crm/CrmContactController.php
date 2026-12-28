<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\ApiController;
use App\Models\ResPartner;
use App\Services\Crm\CrmAudit;
use App\Services\Crm\CrmPartnerService;
use Illuminate\Http\Request;

class CrmContactController extends ApiController
{
    public function __construct(private readonly CrmPartnerService $partnerService)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = ResPartner::query()
            ->where('company_id', $user->company_id)
            ->where('is_company', false)
            ->with(['parent', 'salesperson']);

        if ($request->filled('parent_id')) {
            $query->where('parent_id', (int) $request->input('parent_id'));
        }

        if ($request->filled('search')) {
            $s = $request->input('search');
            $query->where(function ($q) use ($s): void {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%")
                    ->orWhere('function', 'like', "%{$s}%");
            });
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 25)));

        return $this->success($query->orderBy('name')->paginate($perPage));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:200',
            'parent_id' => 'nullable|exists:res_partners,id',
            'email' => 'nullable|email|max:200',
            'phone' => 'nullable|string|max:50',
            'function' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ]);

        if (! empty($validated['parent_id'])) {
            ResPartner::where('company_id', $user->company_id)->findOrFail((int) $validated['parent_id']);
        }

        $dup = $this->partnerService->findDuplicate(
            (int) $user->company_id,
            $validated['email'] ?? null,
            $validated['phone'] ?? null,
            $validated['name'],
            false
        );
        if ($dup && ! $request->boolean('allow_duplicate', false)) {
            return response()->json([
                'success' => false,
                'message' => 'A contact with matching email or phone already exists.',
                'duplicate' => $dup,
            ], 422);
        }

        $contact = ResPartner::create(array_merge($validated, [
            'company_id' => $user->company_id,
            'is_company' => false,
            'is_customer' => true,
            'type' => 'contact',
            'active' => true,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]));

        CrmAudit::log('contact_created', 'res_partner', $contact->id, null, CrmAudit::snapshot($contact), $user->id, $user->company_id);

        return $this->success($contact->load(['parent', 'salesperson']), 'Contact created', 201);
    }

    public function update(Request $request, ResPartner $contact)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $contact->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:200',
            'parent_id' => 'nullable|exists:res_partners,id',
            'email' => 'nullable|email|max:200',
            'phone' => 'nullable|string|max:50',
            'function' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'active' => 'sometimes|boolean',
        ]);

        $before = CrmAudit::snapshot($contact);
        $contact->update(array_merge($validated, ['updated_by' => $user->id]));
        CrmAudit::log('contact_updated', 'res_partner', $contact->id, $before, CrmAudit::snapshot($contact), $user->id, $contact->company_id);

        return $this->success($contact->fresh(['parent', 'salesperson']));
    }

    public function destroy(Request $request, ResPartner $contact)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $contact->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $before = CrmAudit::snapshot($contact);
        $contact->delete();
        CrmAudit::log('contact_deleted', 'res_partner', $contact->id, $before, null, $user->id, $contact->company_id);

        return $this->success(['deleted' => true]);
    }
}
