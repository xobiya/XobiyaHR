<?php

namespace App\Services\Hr;

use App\Exceptions\HrWorkflowException;
use App\Models\Account;
use App\Models\AccountMove;
use App\Models\AccountMoveLine;
use App\Models\Hr\HrExpense;
use App\Models\Hr\HrExpenseCategory;
use App\Models\Hr\HrPayslip;
use App\Models\Journal;

/**
 * Creates draft accounting entries for payroll and expense postings.
 * Deliberately fails with an actionable error when accounts/journals are not configured.
 */
class HrAccountingBridge
{
    public function postPayroll(HrPayslip $payslip): AccountMove
    {
        if ($payslip->accounting_move_id) {
            return AccountMove::findOrFail($payslip->accounting_move_id);
        }
        $companyId = $payslip->company_id;
        $journal = $this->journal($companyId);
        $expenseAccount = $this->accountByType($companyId, ['expense']);
        $payableAccount = $this->accountByType($companyId, ['payable', 'liability']);
        if (! $journal || ! $expenseAccount || ! $payableAccount) {
            throw new HrWorkflowException(
                'Accounting is not configured for payroll: provide an active general journal and an expense and payable account for this company.'
            );
        }

        $gross = (float) $payslip->gross_pay;
        $net = (float) $payslip->net_pay;
        $deductions = (float) $payslip->total_deductions;
        $total = max($gross, 0.0);

        $move = AccountMove::create([
            'company_id' => $companyId,
            'journal_id' => $journal->id,
            'name' => 'HR-PAY-'.$payslip->id,
            'ref' => 'Payslip #'.$payslip->id,
            'date' => now()->toDateString(),
            'amount_total' => $total,
            'amount_residual' => $total,
            'state' => 'draft',
            'move_type' => 'entry',
        ]);

        $lines = [];
        $lines[] = $this->line($move, $journal, $expenseAccount, 'Salary expense', $gross, 0);
        $lines[] = $this->line($move, $journal, $payableAccount, 'Net salary payable', 0, $net);
        if ($deductions > 0.001) {
            $lines[] = $this->line($move, $journal, $payableAccount, 'Payroll deductions payable', 0, $deductions);
        }
        // Balance rounding differences on the expense line if any.
        $debits = array_sum(array_column($lines, 'debit'));
        $credits = array_sum(array_column($lines, 'credit'));
        if (abs($debits - $credits) > 0.001) {
            $lines[0]['debit'] = round($lines[0]['debit'] + ($credits - $debits), 2);
        }
        foreach ($lines as $line) {
            AccountMoveLine::create($line);
        }

        $payslip->accounting_move_id = $move->id;
        $payslip->save();
        return $move;
    }

    public function postExpense(HrExpense $expense): AccountMove
    {
        if ($expense->accounting_move_id) {
            return AccountMove::findOrFail($expense->accounting_move_id);
        }
        $companyId = $expense->company_id;
        $category = HrExpenseCategory::withoutGlobalScopes()->findOrFail($expense->category_id);
        $journal = $this->journal($companyId);
        $expenseAccount = $category->account_code
            ? Account::where('company_id', $companyId)->where('code', $category->account_code)->first()
            : null;
        $creditAccount = $this->accountByType($companyId, ['payable', 'liability']);
        if (! $journal || ! $expenseAccount || ! $creditAccount) {
            throw new HrWorkflowException(
                'Accounting is not configured for expenses: set a valid expense account code on the category and ensure a payable account and general journal exist.'
            );
        }

        $amount = round((float) $expense->amount, 2);
        $move = AccountMove::create([
            'company_id' => $companyId,
            'journal_id' => $journal->id,
            'name' => 'HR-EXP-'.$expense->id,
            'ref' => 'Expense #'.$expense->id,
            'date' => $expense->expense_date,
            'amount_total' => $amount,
            'amount_residual' => $amount,
            'state' => 'draft',
            'move_type' => 'entry',
        ]);
        AccountMoveLine::create($this->line($move, $journal, $expenseAccount, $expense->description, $amount, 0));
        AccountMoveLine::create($this->line($move, $journal, $creditAccount, 'Employee reimbursement payable', 0, $amount));

        $expense->accounting_move_id = $move->id;
        $expense->save();
        return $move;
    }

    private function journal(int $companyId): ?Journal
    {
        return Journal::where('company_id', $companyId)
            ->where('is_active', true)
            ->whereIn('type', ['general', 'miscellaneous', 'entry'])
            ->orderBy('sequence')
            ->first();
    }

    private function accountByType(int $companyId, array $types): ?Account
    {
        return Account::where('company_id', $companyId)
            ->whereIn('account_type', $types)
            ->where('is_active', true)
            ->orderBy('sequence')
            ->first();
    }

    private function line(AccountMove $move, Journal $journal, Account $account, string $name, float $debit, float $credit): array
    {
        return [
            'move_id' => $move->id,
            'account_id' => $account->id,
            'journal_id' => $journal->id,
            'name' => $name,
            'debit' => round($debit, 2),
            'credit' => round($credit, 2),
            'amount_currency' => round($debit > 0 ? $debit : $credit, 2),
            'currency_rate' => 1,
            'sequence' => 10,
        ];
    }
}
