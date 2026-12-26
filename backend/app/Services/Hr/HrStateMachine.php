<?php

namespace App\Services\Hr;

use App\Exceptions\HrWorkflowException;

/**
 * Declarative state machine shared by every HR workflow.
 */
class HrStateMachine
{
    public const TRANSITIONS = [
        'requisition' => [
            'draft' => ['submitted', 'cancelled'],
            'submitted' => ['approved', 'cancelled'],
            'approved' => ['published', 'cancelled'],
            'published' => ['closed', 'cancelled'],
        ],
        'offer' => [
            'draft' => ['sent'],
            'sent' => ['accepted', 'declined'],
        ],
        'leave_allocation' => [
            'draft' => ['approved', 'rejected'],
        ],
        'leave_request' => [
            'draft' => ['submitted', 'cancelled'],
            'submitted' => ['manager_approved', 'approved', 'rejected', 'cancelled'],
            'manager_approved' => ['approved', 'rejected', 'cancelled'],
            'approved' => ['cancelled'],
        ],
        'contract' => [
            'draft' => ['active', 'terminated'],
            'active' => ['expired', 'terminated', 'renewed'],
            'expired' => ['renewed'],
        ],
        'payroll_period' => [
            'draft' => ['open'],
            'open' => ['locked'],
            'locked' => ['posted'],
        ],
        'payslip' => [
            'draft' => ['validated', 'cancelled'],
            'validated' => ['approved', 'cancelled'],
            'approved' => ['posted', 'cancelled'],
        ],
        'expense' => [
            'draft' => ['submitted'],
            'submitted' => ['approved', 'refused'],
            'approved' => ['posted', 'refused'],
            'posted' => ['reimbursed'],
        ],
        'appraisal_cycle' => [
            'draft' => ['active', 'closed'],
            'active' => ['closed'],
        ],
        'appraisal' => [
            'draft' => ['self_review', 'manager_review'],
            'self_review' => ['manager_review'],
            'manager_review' => ['finalized'],
        ],
        'goal' => [
            'draft' => ['in_progress', 'cancelled'],
            'in_progress' => ['achieved', 'missed', 'cancelled'],
        ],
        'training_program' => [
            'draft' => ['open', 'cancelled'],
            'open' => ['ongoing', 'completed', 'cancelled'],
            'ongoing' => ['completed', 'cancelled'],
        ],
        'training_enrollment' => [
            'enrolled' => ['in_progress', 'completed', 'cancelled'],
            'in_progress' => ['completed', 'cancelled'],
        ],
    ];

    public static function assert(string $entity, string $from, string $to): void
    {
        $allowed = self::TRANSITIONS[$entity][$from] ?? [];
        if (! in_array($to, $allowed, true)) {
            throw new HrWorkflowException(
                "Invalid {$entity} transition: '{$from}' cannot transition to '{$to}'."
            );
        }
    }

    public static function targets(string $entity, string $from): array
    {
        return self::TRANSITIONS[$entity][$from] ?? [];
    }
}
