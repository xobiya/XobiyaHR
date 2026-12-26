<?php

namespace App\Http\Controllers\Api\Hr;

use App\Exceptions\HrWorkflowException;
use App\Models\Hr\HrAttachment;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrExpense;
use App\Models\Hr\HrExpenseCategory;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrAccountingBridge;
use App\Services\Hr\HrAttachmentService;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrStateMachine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Employee expense claims: submission, receipt storage, approval, posting to
 * the accounting bridge and reimbursement tracking.
 */
class HrExpenseController extends HrController
{
    public function __construct(
        private readonly HrAccountingBridge $bridge,
        private readonly HrAttachmentService $attachments
    ) {
    }

    private function canManage(Request $request): bool
    {
        return HrAccess::can($request->user(), 'expense.approve')
            || HrAccess::can($request->user(), 'expense.post')
            || HrAccess::can($request->user(), 'payroll.manage');
    }

    private function assertInScope(Request $request, int $employeeId): void
    {
        $scoped = $this->scopedEmployeeIds($request);
        if ($scoped !== null && ! in_array($employeeId, $scoped, true)) {
            abort(403, 'Forbidden: employee is outside your department scope.');
        }
    }

    private function assertCanView(Request $request, HrExpense $expense): void
    {
        $own = $this->currentEmployee($request);
        if ($own && (int) $own->id === (int) $expense->employee_id) {
            return;
        }
        if (! $this->canManage($request)) {
            abort(403, 'Forbidden: you can only access your own expenses.');
        }
        $this->assertInScope($request, $expense->employee_id);
    }

    public function categories(Request $request)
    {
        return $this->success(
            HrExpenseCategory::where('company_id', $this->companyId($request))->orderBy('name')->get()
        );
    }

    public function storeCategory(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'code' => 'required|string|max:30',
            'name' => 'required|string|max:120',
            'account_code' => 'nullable|string|max:50',
            'requires_receipt' => 'sometimes|boolean',
            'max_amount' => 'nullable|numeric|min:0',
            'active' => 'sometimes|boolean',
        ]);
        if (HrExpenseCategory::withoutGlobalScopes()->where('company_id', $companyId)->where('code', $data['code'])->exists()) {
            return $this->error('An expense category with this code already exists.', 422);
        }
        $data['company_id'] = $companyId;
        $category = HrExpenseCategory::create($data);
        HrAudit::log('expense_category_created', 'expense_category', $category->id, null, HrAudit::snapshot($category));
        return $this->success($category, 'Expense category created', 201);
    }

    public function updateCategory(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $category = HrExpenseCategory::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|string|max:120',
            'account_code' => 'nullable|string|max:50',
            'requires_receipt' => 'sometimes|boolean',
            'max_amount' => 'nullable|numeric|min:0',
            'active' => 'sometimes|boolean',
        ]);
        $before = HrAudit::snapshot($category);
        $category->update($data);
        HrAudit::log('expense_category_updated', 'expense_category', $category->id, $before, HrAudit::snapshot($category));
        return $this->success($category, 'Expense category updated');
    }

    public function deleteCategory(Request $request, $id)
    {
        $category = HrExpenseCategory::where('company_id', $this->companyId($request))->findOrFail($id);
        if (HrExpense::withoutGlobalScopes()->where('category_id', $category->id)->exists()) {
            return $this->error('Category is in use by expenses; deactivate it instead.', 422);
        }
        $category->delete();
        return $this->success(['deleted' => true], 'Expense category deleted');
    }

    public function index(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrExpense::where('company_id', $companyId)
            ->with(['employee:id,employee_code,first_name,last_name,user_id,department_id', 'category:id,name,code']);
        if (! $this->canManage($request)) {
            $employee = $this->currentEmployee($request);
            $query->where('employee_id', $employee?->id ?? 0);
        } else {
            $scoped = $this->scopedEmployeeIds($request);
            if ($scoped !== null) {
                $query->whereIn('employee_id', $scoped ?: [0]);
            }
            if ($request->filled('employee_id')) {
                $query->where('employee_id', $request->input('employee_id'));
            }
        }
        foreach (['category_id', 'status'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }
        if ($request->filled('date_from')) {
            $query->where('expense_date', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('expense_date', '<=', $request->input('date_to'));
        }
        $result = $this->paginate($query, $request, ['description', 'merchant'], ['id', 'expense_date', 'amount', 'status'], 'id');
        $result['data'] = collect($result['data'])->map(function ($e) {
            $e['employee_name'] = isset($e['employee']) ? trim($e['employee']['first_name'].' '.$e['employee']['last_name']) : null;
            $e['employee_code'] = $e['employee']['employee_code'] ?? null;
            $e['category_name'] = $e['category']['name'] ?? null;
            unset($e['employee'], $e['category']);
            return $e;
        })->all();
        return $this->success($result);
    }

    public function show(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $expense = HrExpense::where('company_id', $companyId)
            ->with(['employee:id,employee_code,first_name,last_name,user_id', 'category:id,name,code', 'receipt:id,original_name,mime_type,size_bytes'])
            ->findOrFail($id);
        $this->assertCanView($request, $expense);
        return $this->success($expense);
    }

    private function validatePayload(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        return $request->validate([
            'employee_id' => 'nullable|integer',
            'category_id' => $partial ? 'sometimes|integer' : 'required|integer',
            'description' => $partial ? 'sometimes|string|max:255' : 'required|string|max:255',
            'amount' => $partial ? 'sometimes|numeric|min:0.01' : 'required|numeric|min:0.01',
            'currency_code' => 'sometimes|string|max:10',
            'expense_date' => $partial ? 'sometimes|date' : 'required|date',
            'merchant' => 'nullable|string|max:150',
            'payment_mode' => 'sometimes|in:own_account,company_account',
            'cost_center' => 'nullable|string|max:80',
            'receipt' => 'nullable|file|max:5120',
        ]);
    }

    private function assertCategoryRules(HrExpenseCategory $category, float $amount, bool $hasReceipt): ?string
    {
        if (! $category->active) {
            return 'Expense category is inactive.';
        }
        if ($category->max_amount !== null && $amount > (float) $category->max_amount) {
            return "Amount exceeds the category maximum of {$category->max_amount}.";
        }
        if ($category->requires_receipt && ! $hasReceipt) {
            return 'A receipt is required for this expense category.';
        }
        return null;
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $this->validatePayload($request);
        $canManage = $this->canManage($request);
        $employee = ($canManage && ! empty($data['employee_id']))
            ? HrEmployee::where('company_id', $companyId)->find($data['employee_id'])
            : $this->currentEmployee($request);
        if (! $employee) {
            return $this->error('No employee profile is linked to your user account.', 422);
        }
        $this->assertInScope($request, $employee->id);
        $category = HrExpenseCategory::where('company_id', $companyId)->findOrFail($data['category_id']);
        $hasReceipt = $request->hasFile('receipt');
        if ($error = $this->assertCategoryRules($category, (float) $data['amount'], $hasReceipt)) {
            return $this->error($error, 422);
        }
        $company = \App\Models\Company::find($companyId);
        $receiptId = null;
        if ($hasReceipt) {
            try {
                $attachment = $this->attachments->store($request->file('receipt'), $companyId, 'receipt', $employee->id, false, $request->user()->id);
                $receiptId = $attachment->id;
            } catch (HrWorkflowException $e) {
                return $this->error($e->getMessage(), 422);
            }
        }
        $expense = HrExpense::create([
            'company_id' => $companyId,
            'employee_id' => $employee->id,
            'category_id' => $category->id,
            'description' => $data['description'],
            'amount' => round((float) $data['amount'], 2),
            'currency_code' => $data['currency_code'] ?? $company?->currency_code ?? 'ETB',
            'expense_date' => $data['expense_date'],
            'merchant' => $data['merchant'] ?? null,
            'payment_mode' => $data['payment_mode'] ?? 'own_account',
            'cost_center' => $data['cost_center'] ?? null,
            'receipt_attachment_id' => $receiptId,
            'status' => 'draft',
        ]);
        HrAudit::log('expense_created', 'expense', $expense->id, null, HrAudit::snapshot($expense));
        return $this->success($expense->load(['category:id,name', 'employee:id,employee_code,first_name,last_name']), 'Expense created', 201);
    }

    public function update(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $expense = HrExpense::where('company_id', $companyId)->findOrFail($id);
        if ($expense->status !== 'draft') {
            return $this->error('Only draft expenses can be edited.', 422);
        }
        $this->assertCanView($request, $expense);
        $data = $this->validatePayload($request, true);
        $categoryId = $data['category_id'] ?? $expense->category_id;
        $category = HrExpenseCategory::where('company_id', $companyId)->findOrFail($categoryId);
        $amount = isset($data['amount']) ? (float) $data['amount'] : (float) $expense->amount;
        $hasReceipt = $request->hasFile('receipt') || (bool) $expense->receipt_attachment_id;
        if ($error = $this->assertCategoryRules($category, $amount, $hasReceipt)) {
            return $this->error($error, 422);
        }
        $before = HrAudit::snapshot($expense);
        unset($data['receipt'], $data['employee_id']);
        if ($request->hasFile('receipt')) {
            $old = $expense->receipt_attachment_id
                ? HrAttachment::where('company_id', $companyId)->find($expense->receipt_attachment_id)
                : null;
            try {
                $attachment = $this->attachments->store($request->file('receipt'), $companyId, 'receipt', $expense->employee_id, false, $request->user()->id);
                $data['receipt_attachment_id'] = $attachment->id;
                if ($old) {
                    $this->attachments->delete($old);
                }
            } catch (HrWorkflowException $e) {
                return $this->error($e->getMessage(), 422);
            }
        }
        $expense->update($data);
        HrAudit::log('expense_updated', 'expense', $expense->id, $before, HrAudit::snapshot($expense));
        return $this->success($expense->fresh(['category:id,name', 'receipt:id,original_name,mime_type,size_bytes']), 'Expense updated');
    }

    public function destroy(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $expense = HrExpense::where('company_id', $companyId)->findOrFail($id);
        if ($expense->status !== 'draft') {
            return $this->error('Only draft expenses can be deleted.', 422);
        }
        $this->assertCanView($request, $expense);
        if ($expense->receipt_attachment_id) {
            $attachment = HrAttachment::where('company_id', $companyId)->find($expense->receipt_attachment_id);
            if ($attachment) {
                $this->attachments->delete($attachment);
            }
        }
        HrAudit::log('expense_deleted', 'expense', $expense->id, HrAudit::snapshot($expense));
        $expense->delete();
        return $this->success(['deleted' => true], 'Expense deleted');
    }

    public function action(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $expense = HrExpense::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'target' => 'required|in:submitted,approved,refused,posted,reimbursed',
            'note' => 'nullable|string|max:1000',
            'refusal_reason' => 'nullable|string|max:1000',
        ]);
        $target = $data['target'];
        $user = $request->user();
        $own = $this->currentEmployee($request);
        $isOwner = $own && (int) $own->id === (int) $expense->employee_id;

        if (! $isOwner) {
            $this->assertInScope($request, $expense->employee_id);
        }
        if ($target === 'submitted' && ! $isOwner && ! $this->canManage($request)) {
            return $this->error('Forbidden: you can only submit your own expenses.', 403);
        }
        if (in_array($target, ['approved', 'refused'], true) && ! HrAccess::can($user, 'expense.approve') && ! HrAccess::can($user, 'payroll.manage')) {
            return $this->error('Forbidden: missing expense approval permission.', 403);
        }
        if ($target === 'posted' && ! HrAccess::can($user, 'expense.post') && ! HrAccess::can($user, 'payroll.manage')) {
            return $this->error('Forbidden: missing expense posting permission.', 403);
        }
        if ($target === 'reimbursed' && ! HrAccess::can($user, 'expense.approve') && ! HrAccess::can($user, 'expense.post') && ! HrAccess::can($user, 'payroll.manage')) {
            return $this->error('Forbidden: missing reimbursement permission.', 403);
        }
        HrStateMachine::assert('expense', $expense->status, $target);

        if ($target === 'submitted') {
            $category = HrExpenseCategory::withoutGlobalScopes()->findOrFail($expense->category_id);
            if ($error = $this->assertCategoryRules($category, (float) $expense->amount, (bool) $expense->receipt_attachment_id)) {
                return $this->error($error, 422);
            }
        }
        if ($target === 'refused' && empty($data['refusal_reason']) && empty($data['note'])) {
            return $this->error('A refusal reason is required.', 422);
        }

        $before = HrAudit::snapshot($expense);
        DB::transaction(function () use ($expense, $target, $user, $data, $before, $companyId) {
            if ($target === 'approved') {
                $expense->approved_by = $user->id;
                $expense->approved_at = now();
            } elseif ($target === 'refused') {
                $expense->refusal_reason = $data['refusal_reason'] ?? $data['note'] ?? null;
            } elseif ($target === 'posted') {
                $this->bridge->postExpense($expense);
                $expense->posted_by = $user->id;
                $expense->posted_at = now();
            } elseif ($target === 'reimbursed') {
                $expense->reimbursed_at = now();
            }
            $expense->status = $target;
            $expense->save();
            HrAudit::log('expense_'.$target, 'expense', $expense->id, $before, HrAudit::snapshot($expense));
            $recipient = HrEmployee::withoutGlobalScopes()->where('id', $expense->employee_id)->value('user_id');
            if ($recipient && in_array($target, ['approved', 'refused', 'reimbursed'], true)) {
                HrAudit::notify($companyId, $recipient, 'Expense '.$target, "Expense #{$expense->id} ({$expense->description}) is now {$target}.", 'expense', 'expense', $expense->id);
            }
        });
        return $this->success($expense->fresh(['category:id,name', 'employee:id,employee_code,first_name,last_name']), 'Expense updated');
    }

    public function report(Request $request)
    {
        $companyId = $this->companyId($request);
        $from = $request->input('date_from', now()->startOfMonth()->toDateString());
        $to = $request->input('date_to', now()->toDateString());
        $query = HrExpense::where('company_id', $companyId)->whereBetween('expense_date', [$from, $to]);
        $scoped = $this->scopedEmployeeIds($request);
        if ($scoped !== null) {
            $query->whereIn('employee_id', $scoped ?: [0]);
        }
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }
        $expenses = $query->get();
        $categories = HrExpenseCategory::withoutGlobalScopes()->where('company_id', $companyId)->get()->keyBy('id');
        $byCategory = $expenses->groupBy('category_id')->map(function ($rows, $categoryId) use ($categories) {
            return [
                'category_id' => (int) $categoryId,
                'category_name' => $categories->get($categoryId)?->name ?? 'Unknown',
                'claims' => $rows->count(),
                'amount' => round((float) $rows->sum('amount'), 2),
                'by_status' => $rows->groupBy('status')->map(fn ($r) => ['claims' => $r->count(), 'amount' => round((float) $r->sum('amount'), 2)])->values(),
            ];
        })->values();
        $byStatus = $expenses->groupBy('status')->map(fn ($rows, $status) => [
            'status' => $status,
            'claims' => $rows->count(),
            'amount' => round((float) $rows->sum('amount'), 2),
        ])->values();
        return $this->success([
            'date_from' => $from,
            'date_to' => $to,
            'totals' => [
                'claims' => $expenses->count(),
                'amount' => round((float) $expenses->sum('amount'), 2),
                'posted_amount' => round((float) $expenses->whereIn('status', ['posted', 'reimbursed'])->sum('amount'), 2),
                'pending_amount' => round((float) $expenses->whereIn('status', ['draft', 'submitted', 'approved'])->sum('amount'), 2),
            ],
            'by_category' => $byCategory,
            'by_status' => $byStatus,
        ]);
    }
}
