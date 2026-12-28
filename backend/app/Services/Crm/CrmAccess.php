<?php

namespace App\Services\Crm;

use App\Models\CrmLead;
use App\Models\CrmTeam;
use App\Models\CrmTeamMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Central role -> permission matrix and record-level visibility scope for CRM.
 * Mirrors the RBAC table in docs/CRM_REQUIREMENTS.md and is enforced server-side.
 */
class CrmAccess
{
    public const ALL = '*';

    private const ROLE_PERMISSIONS = [
        'admin' => [self::ALL],
        'super-admin' => [self::ALL],
        'super_admin' => [self::ALL],
        'crm_admin' => [self::ALL],
        'crm_manager' => [self::ALL],
        'manager' => [self::ALL],
        'sales_manager' => [
            'crm.view', 'crm.lead.view_assigned', 'crm.lead.view_team', 'crm.lead.view_all',
            'crm.lead.create', 'crm.lead.edit', 'crm.lead.delete', 'crm.lead.assign', 'crm.lead.convert',
            'crm.opportunity.manage', 'crm.stage.configure', 'crm.team.manage',
            'crm.customer.manage', 'crm.activity.manage', 'crm.report.view',
            'crm.export', 'crm.configuration.manage', 'crm.reopen',
        ],
        'sales_team_leader' => [
            'crm.view', 'crm.lead.view_assigned', 'crm.lead.view_team',
            'crm.lead.create', 'crm.lead.edit', 'crm.lead.assign', 'crm.lead.convert',
            'crm.opportunity.manage', 'crm.customer.manage', 'crm.activity.manage',
            'crm.report.view',
        ],
        'salesperson' => [
            'crm.view', 'crm.lead.view_assigned',
            'crm.lead.create', 'crm.lead.edit', 'crm.lead.convert',
            'crm.opportunity.manage', 'crm.customer.manage', 'crm.activity.manage',
            'crm.report.view',
        ],
        'sales' => [
            'crm.view', 'crm.lead.view_assigned',
            'crm.lead.create', 'crm.lead.edit', 'crm.lead.convert',
            'crm.opportunity.manage', 'crm.customer.manage', 'crm.activity.manage',
            'crm.report.view',
        ],
        'crm_viewer' => [
            'crm.view', 'crm.lead.view_all', 'crm.report.view',
        ],
    ];

    public static function can(?User $user, string $permission): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->is_super_admin) {
            return true;
        }
        $role = strtolower((string) ($user->role ?? ''));
        $permissions = self::ROLE_PERMISSIONS[$role] ?? [];
        if (in_array(self::ALL, $permissions, true)) {
            return true;
        }

        return in_array($permission, $permissions, true);
    }

    public static function permissionsFor(?User $user): array
    {
        if (! $user) {
            return [];
        }
        if ($user->is_super_admin) {
            return ['*'];
        }
        $role = strtolower((string) ($user->role ?? ''));
        $permissions = self::ROLE_PERMISSIONS[$role] ?? [];
        if (in_array(self::ALL, $permissions, true)) {
            return ['*'];
        }

        return array_values(array_unique($permissions));
    }

    public static function isSuperAdmin(?User $user): bool
    {
        return (bool) ($user?->is_super_admin ?? false)
            || in_array(strtolower((string) ($user?->role ?? '')), ['admin', 'super-admin', 'super_admin'], true);
    }

    /**
     * Team IDs where the user is either a team member or the team leader.
     */
    public static function userTeamIds(User $user): array
    {
        $memberTeamIds = CrmTeamMember::query()
            ->where('user_id', $user->id)
            ->pluck('team_id')
            ->all();

        $leaderTeamIds = CrmTeam::query()
            ->where('company_id', $user->company_id)
            ->where('leader_id', $user->id)
            ->pluck('id')
            ->all();

        return array_values(array_unique(array_map('intval', array_merge($memberTeamIds, $leaderTeamIds))));
    }

    /**
     * Enforce tenant + role record-level visibility on a CrmLead query.
     */
    public static function scopeLeadQuery(Builder $query, User $user, ?int $explicitCompanyId = null): Builder
    {
        $companyId = ($user->is_super_admin && $explicitCompanyId) ? $explicitCompanyId : (int) $user->company_id;
        $query->where('crm_leads.company_id', $companyId);

        if (self::can($user, 'crm.lead.view_all')) {
            return $query;
        }

        $teamIds = self::userTeamIds($user);

        if (self::can($user, 'crm.lead.view_team')) {
            return $query->where(function (Builder $q) use ($user, $teamIds): void {
                $q->where('crm_leads.user_id', $user->id)
                    ->orWhereNull('crm_leads.user_id');
                if ($teamIds !== []) {
                    $q->orWhereIn('crm_leads.team_id', $teamIds);
                }
            });
        }

        if (self::can($user, 'crm.lead.view_assigned')) {
            return $query->where(function (Builder $q) use ($user, $teamIds): void {
                $q->where('crm_leads.user_id', $user->id)
                    ->orWhereNull('crm_leads.user_id');
                if ($teamIds !== []) {
                    $q->orWhere(function (Builder $sub) use ($teamIds): void {
                        $sub->whereIn('crm_leads.team_id', $teamIds)
                            ->where('crm_leads.type', 'opportunity');
                    });
                }
            });
        }

        // Deny by default if the user has no lead view permission.
        return $query->whereRaw('1 = 0');
    }

    /**
     * Check whether the user can view (or mutate) a specific CrmLead record.
     */
    public static function canAccessLead(User $user, CrmLead $lead, bool $forMutation = false): bool
    {
        if ((int) $lead->company_id !== (int) $user->company_id) {
            return false;
        }

        if ($forMutation && strtolower((string) ($user->role ?? '')) === 'crm_viewer') {
            return false;
        }

        if (self::can($user, 'crm.lead.view_all')) {
            return true;
        }

        if ((int) $lead->user_id === (int) $user->id || $lead->user_id === null) {
            return true;
        }

        $teamIds = self::userTeamIds($user);
        if (self::can($user, 'crm.lead.view_team') && $lead->team_id && in_array((int) $lead->team_id, $teamIds, true)) {
            return true;
        }

        if (self::can($user, 'crm.lead.view_assigned') && $lead->type === 'opportunity' && $lead->team_id && in_array((int) $lead->team_id, $teamIds, true)) {
            return true;
        }

        return false;
    }
}
