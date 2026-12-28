import { useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
  Activity,
  BarChart3,
  Building2,
  Contact,
  Flag,
  GitBranch,
  Globe,
  Handshake,
  LayoutDashboard,
  MessageSquare,
  Settings,
  Target,
  Users,
} from 'lucide-react';
import { useApi } from '@/lib/api';
import { KanbanSkeleton } from '@/components/loading/Skeleton';
import ErrorState from '@/components/states/ErrorState';
import ErpFacetSearch from '@/components/search/ErpFacetSearch';
import {
  applyFacetSearch,
  type CustomFilterRule,
  type ErpSearchConfig,
  type FacetChip,
  type MatchMode,
} from '@/components/search/types';
import CrmDashboardView from './CrmDashboardView';
import LeadsKanban from './LeadsKanban';
import PipelineView from './PipelineView';
import CrmPartnersView from './CrmPartnersView';
import { CrmActivitiesView, CrmCommunicationView, CrmTeamsView } from './CrmTeamsActivitiesView';
import { CrmConfigurationView, CrmLostView, CrmReportsView, CrmSourcesView } from './CrmAnalyticsConfigView';
import type { CrmLeadRecord, CrmSectionId } from './types';

const SECTIONS: { id: CrmSectionId; label: string; icon: typeof LayoutDashboard }[] = [
  { id: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
  { id: 'leads', label: 'Leads', icon: Handshake },
  { id: 'opportunities', label: 'Opportunities', icon: Target },
  { id: 'pipeline', label: 'Pipeline', icon: GitBranch },
  { id: 'customers', label: 'Customers', icon: Building2 },
  { id: 'contacts', label: 'Contacts', icon: Contact },
  { id: 'teams', label: 'Sales Teams', icon: Users },
  { id: 'activities', label: 'Activities', icon: Activity },
  { id: 'lost', label: 'Lost Deals', icon: Flag },
  { id: 'sources', label: 'Sources & UTM', icon: Globe },
  { id: 'communication', label: 'Notes & Feed', icon: MessageSquare },
  { id: 'reports', label: 'Reports', icon: BarChart3 },
  { id: 'configuration', label: 'Configuration', icon: Settings },
];

const CRM_SEARCH_CONFIG: ErpSearchConfig = {
  moduleId: 'crm',
  placeholder: 'Search CRM (try company, email, ref, status, or open filters)...',
  numericTotalField: 'expected_revenue',
  fields: [
    { id: 'name', label: 'Deal / Lead', type: 'text' },
    { id: 'reference', label: 'Reference', type: 'text' },
    { id: 'partner_name', label: 'Account', type: 'text' },
    { id: 'email', label: 'Email', type: 'text' },
    { id: 'status', label: 'Status', type: 'text' },
    { id: 'expected_revenue', label: 'Expected Revenue', type: 'number' },
  ],
  filters: [
    { id: 'type-lead', label: 'Leads', field: 'type', operator: 'eq', value: 'lead' },
    { id: 'type-opp', label: 'Opportunities', field: 'type', operator: 'eq', value: 'opportunity' },
    { id: 'st-new', label: 'Status: New', field: 'status', operator: 'eq', value: 'new' },
    { id: 'st-qual', label: 'Status: Qualified', field: 'status', operator: 'eq', value: 'qualified' },
    { id: 'st-conv', label: 'Status: Converted', field: 'status', operator: 'eq', value: 'converted' },
    { id: 'st-lost', label: 'Status: Lost', field: 'status', operator: 'eq', value: 'lost' },
    { id: 'dt-month', label: 'Created This Month', field: 'date_period', operator: 'eq', value: 'month', category: 'date' },
    { id: 'dt-quarter', label: 'Created This Quarter', field: 'date_period', operator: 'eq', value: 'quarter', category: 'date' },
    { id: 'dt-year', label: 'Created This Year', field: 'date_period', operator: 'eq', value: 'year', category: 'date' },
  ],
  groups: [
    { id: 'g-status', label: 'Status', field: 'status' },
    { id: 'g-type', label: 'Type', field: 'type' },
    { id: 'g-source', label: 'Source', field: 'source' },
  ],
};

export default function Crm() {
  const { api } = useApi();
  const [searchParams, setSearchParams] = useSearchParams();
  const tabParam = searchParams.get('tab') as CrmSectionId | null;
  const activeSection: CrmSectionId = SECTIONS.some((s) => s.id === tabParam) ? tabParam! : 'dashboard';

  const [chips, setChips] = useState<FacetChip[]>([]);
  const [customRules, setCustomRules] = useState<CustomFilterRule[]>([]);
  const [matchMode, setMatchMode] = useState<MatchMode>('all');

  const configQuery = useQuery({
    queryKey: ['erp', 'crm', 'configuration'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/configuration', {}, { signal }))?.data ?? {},
  });

  const teamsQuery = useQuery({
    queryKey: ['erp', 'crm', 'teams-list'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/teams', {}, { signal }))?.data ?? [],
  });

  const leadsQuery = useQuery({
    queryKey: ['erp', 'crm', 'leads'],
    queryFn: async ({ signal }) => {
      const res = await api.get('/api/crm/leads', { page: 1, per_page: 200 }, { signal });
      return (res?.data?.data ?? []) as CrmLeadRecord[];
    },
  });

  const config = (configQuery.data ?? {}) as Record<string, any[]>;
  const teams = (teamsQuery.data ?? []) as { id: number; name: string }[];
  const users = (config.users ?? []) as { id: number; name: string }[];
  const stages = (config.stages ?? []) as any[];
  const lostReasons = (config.lost_reasons ?? []) as any[];
  const sources = (config.sources ?? []) as any[];
  const campaigns = (config.campaigns ?? []) as any[];
  const activityTypes = (config.activity_types ?? []) as any[];
  const rawLeads = leadsQuery.data ?? [];

  const filteredLeads = useMemo(() => {
    const normalized = rawLeads.map((l) => ({
      ...l,
      date: l.created_at ?? '',
      source: l.source ?? 'Unattributed',
    }));
    return applyFacetSearch(normalized, chips, customRules, matchMode);
  }, [rawLeads, chips, customRules, matchMode]);

  const setSection = (id: CrmSectionId) => {
    setSearchParams((prev) => {
      const next = new URLSearchParams(prev);
      next.set('tab', id);
      return next;
    });
  };

  return (
    <div className="flex h-full min-h-[75vh] flex-col overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
      <div className="flex min-w-0 flex-1 flex-col overflow-y-auto">
        <div className="flex gap-1.5 overflow-x-auto border-b border-slate-200 p-3 dark:border-slate-700 lg:hidden">
          {SECTIONS.map(({ id, label }) => (
            <button
              key={id}
              type="button"
              onClick={() => setSection(id)}
              className={
                activeSection === id
                  ? 'shrink-0 rounded-md bg-[#FE4E00] px-2.5 py-1.5 text-xs font-semibold text-white'
                  : 'shrink-0 rounded-md px-2.5 py-1.5 text-xs font-medium text-slate-600 dark:text-slate-300'
              }
            >
              {label}
            </button>
          ))}
        </div>

        <header className="flex flex-col gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-700 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex-1 max-w-3xl">
            <ErpFacetSearch
              config={CRM_SEARCH_CONFIG}
              chips={chips}
              onChipsChange={setChips}
              customRules={customRules}
              onCustomRulesChange={setCustomRules}
              matchMode={matchMode}
              onMatchModeChange={setMatchMode}
            />
          </div>
          <span className="hidden sm:inline-flex rounded-full bg-orange-50 px-2.5 py-1 text-xs font-semibold text-[#C23B00] dark:bg-orange-950/60 dark:text-[#FF7438] shrink-0">
            {SECTIONS.find((s) => s.id === activeSection)?.label}
          </span>
        </header>

        <div className="flex-1 p-4 sm:p-6">
          {activeSection === 'dashboard' && <CrmDashboardView teams={teams} users={users} />}

          {(activeSection === 'leads' || activeSection === 'opportunities') && (
            <>
              {leadsQuery.isPending && <KanbanSkeleton />}
              {leadsQuery.isError && (
                <ErrorState
                  message={leadsQuery.error instanceof Error ? leadsQuery.error.message : 'Failed to load records'}
                  onRetry={() => leadsQuery.refetch()}
                />
              )}
              {!leadsQuery.isPending && !leadsQuery.isError && (
                <LeadsKanban
                  mode={activeSection === 'leads' ? 'lead' : 'opportunity'}
                  leads={filteredLeads}
                  stages={stages}
                  teams={teams}
                  users={users}
                  lostReasons={lostReasons}
                  sources={sources}
                />
              )}
            </>
          )}

          {activeSection === 'pipeline' && <PipelineView />}
          {activeSection === 'customers' && <CrmPartnersView mode="customers" />}
          {activeSection === 'contacts' && <CrmPartnersView mode="contacts" />}
          {activeSection === 'teams' && <CrmTeamsView users={users} />}
          {activeSection === 'activities' && <CrmActivitiesView leads={filteredLeads} />}
          {activeSection === 'lost' && <CrmLostView leads={filteredLeads} />}
          {activeSection === 'sources' && <CrmSourcesView sources={sources} campaigns={campaigns} />}
          {activeSection === 'communication' && <CrmCommunicationView leads={filteredLeads} />}
          {activeSection === 'reports' && <CrmReportsView />}
          {activeSection === 'configuration' && (
            <CrmConfigurationView stages={stages} lostReasons={lostReasons} activityTypes={activityTypes} />
          )}
        </div>
      </div>
    </div>
  );
}
