import { useEffect, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { useApi } from '@/lib/api';
import { BarChart3, GitBranch, Handshake, Search, Settings } from 'lucide-react';
import LeadsKanban from './LeadsKanban';
import PipelineView from './PipelineView';
import CrmReports from './CrmReports';
import CrmSettings from './CrmSettings';
import { useModuleData } from '@/hooks/useModuleData';
import { KanbanSkeleton } from '@/components/loading/Skeleton';
import ErrorState from '@/components/states/ErrorState';
import EmptyState from '@/components/states/EmptyState';

type Section = 'leads' | 'pipeline' | 'reports' | 'settings';

const sections: { id: Section; label: string; icon: typeof Handshake }[] = [
  { id: 'leads', label: 'Leads', icon: Handshake },
  { id: 'pipeline', label: 'Pipeline', icon: GitBranch },
  { id: 'reports', label: 'Reports', icon: BarChart3 },
  { id: 'settings', label: 'Settings', icon: Settings },
];

const Crm = () => {
  const { api } = useApi();
  const [section, setSection] = useState<Section>('leads');
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const queryClient = useQueryClient();

  useEffect(() => {
    const timer = window.setTimeout(() => setDebouncedSearch(search), 300);
    return () => window.clearTimeout(timer);
  }, [search]);

  const leadsQuery = useModuleData<{ data?: Record<string, unknown>[] }>({
    module: 'crm',
    resource: 'leads',
    policy: 'search',
    params: { page: 1, per_page: 100, search: debouncedSearch },
    queryFn: ({ signal }) => api.get('/api/leads', { page: 1, per_page: 100, search: debouncedSearch }, { signal }),
  });
  const leads = leadsQuery.data?.data ?? [];

  const handleRowAction = async (action: 'convert' | 'mark-won' | 'mark-lost' | 'restore', lead: Record<string, any>) => {
    const paths: Record<typeof action, string> = {
      convert: `/api/leads/${lead.id}/convert`,
      'mark-won': `/api/leads/${lead.id}/mark-won`,
      'mark-lost': `/api/leads/${lead.id}/mark-lost`,
      restore: `/api/leads/${lead.id}/restore`,
    };
    const body = action === 'mark-lost' ? { lost_reason_id: lead.lost_reason_id ?? null } : undefined;
    try {
      await api.post(paths[action], body);
      await queryClient.invalidateQueries({ queryKey: ['erp'] });
    } catch (err) {
      throw new Error(err instanceof Error ? err.message : `Failed to ${action} lead`);
    }
  };

  return (
    <div className="flex h-full min-h-[70vh] overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
      <aside className="hidden w-56 shrink-0 flex-col border-r border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800/60 sm:flex">
        <div className="flex h-14 items-center border-b border-slate-200 px-4 dark:border-slate-700">
          <h2 className="text-base font-semibold text-slate-800 dark:text-slate-100">Xobiya CRM</h2>
        </div>
        <nav className="flex flex-col gap-1 p-2">
          {sections.map(({ id, label, icon: Icon }) => (
            <button
              key={id}
              type="button"
              onClick={() => setSection(id)}
              className={
                section === id
                  ? 'flex items-center gap-2 rounded-md bg-blue-600 px-3 py-2 text-sm font-medium text-white'
                  : 'flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-200 dark:text-slate-300 dark:hover:bg-slate-700'
              }
            >
              <Icon className="h-4 w-4" />
              {label}
            </button>
          ))}
        </nav>
      </aside>

      <div className="flex min-w-0 flex-1 flex-col overflow-y-auto">
        <div className="flex items-center gap-2 border-b border-slate-200 p-4 dark:border-slate-700 sm:hidden">
          {sections.map(({ id, label }) => (
            <button
              key={id}
              type="button"
              onClick={() => setSection(id)}
              className={
                section === id
                  ? 'rounded-md bg-blue-600 px-3 py-1.5 text-xs font-medium text-white'
                  : 'rounded-md px-3 py-1.5 text-xs font-medium text-slate-600 dark:text-slate-300'
              }
            >
              {label}
            </button>
          ))}
        </div>

        <header className="flex items-center gap-3 border-b border-slate-200 p-4 dark:border-slate-700">
          <Search className="h-4 w-4 shrink-0 text-slate-400" />
          <input
            type="text"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
            aria-label="Search leads" placeholder="Search leads..."
            className="w-full bg-transparent text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none dark:text-slate-100"
          />
        </header>

        <div className="flex-1 p-4 sm:p-6">
          {section === 'leads' && (
            <div className="space-y-4">
              {leadsQuery.isPending && <KanbanSkeleton />}
              {leadsQuery.isError && (
                <ErrorState
                  message={leadsQuery.error instanceof Error ? leadsQuery.error.message : 'Failed to load leads'}
                  onRetry={() => leadsQuery.refetch()}
                />
              )}
              {!leadsQuery.isError && !leadsQuery.isPending && leads.length === 0 && (
                <EmptyState title="No leads found" description="Create a lead or change the search criteria." />
              )}
              {!leadsQuery.isError && (leads.length > 0 || leadsQuery.isFetching) && (
                <div className="space-y-3">
                  {leadsQuery.isFetching && (
                    <div className="text-xs text-slate-500" role="status">Updating results...</div>
                  )}
                <LeadsKanban
                  leads={leads}
                  onRowAction={handleRowAction}
                  api={api}
                  onLeadsChanged={() => queryClient.invalidateQueries({ queryKey: ['erp'] })}
                />
                </div>
              )}
            </div>
          )}
          {section === 'pipeline' && <PipelineView api={api} />}
          {section === 'reports' && <CrmReports api={api} />}
          {section === 'settings' && <CrmSettings api={api} />}
        </div>
      </div>
    </div>
  );
};

export default Crm;
