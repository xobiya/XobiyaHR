<?php

namespace App\Services\Hr;

use App\Exceptions\HrWorkflowException;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrLeaveLedger;

/**
 * Ledger-based leave balance engine. The balance is always SUM(delta_days);
 * every mutation locks the employee row and appends a balanced ledger entry.
 */
class HrLeaveBalanceService
{
    public function balance(int $companyId, int $employeeId, int $leaveTypeId): float
    {
        return (float) HrLeaveLedger::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('employee_id', $employeeId)
            ->where('leave_type_id', $leaveTypeId)
            ->sum('delta_days');
    }

    /**
     * Append a ledger movement. Must be called inside a DB transaction.
     */
    public function apply(
        int $companyId,
        int $employeeId,
        int $leaveTypeId,
        float $deltaDays,
        string $movement,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $note = null,
        ?int $userId = null
    ): HrLeaveLedger {
        // Serialize balance mutations per employee.
        $employee = HrEmployee::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('id', $employeeId)
            ->lockForUpdate()
            ->first();
        if (! $employee) {
            throw new HrWorkflowException('Employee not found for leave balance update.');
        }

        $current = $this->balance($companyId, $employeeId, $leaveTypeId);
        $after = round($current + $deltaDays, 2);

        return HrLeaveLedger::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'employee_id' => $employeeId,
            'leave_type_id' => $leaveTypeId,
            'movement' => $movement,
            'delta_days' => round($deltaDays, 2),
            'balance_after_days' => $after,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'note' => $note,
            'created_by' => $userId,
            'created_at' => now(),
        ]);
    }

    public function assertCanConsume(int $companyId, int $employeeId, int $leaveTypeId, float $days, bool $allowNegative): void
    {
        if ($allowNegative) {
            return;
        }
        $balance = $this->balance($companyId, $employeeId, $leaveTypeId);
        if (($balance + 0.0001) < $days) {
            throw new HrWorkflowException(
                "Insufficient leave balance: available {$balance} day(s), requested {$days} day(s)."
            );
        }
    }
}
