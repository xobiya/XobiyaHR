import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
  Bar,
  BarChart,
  CartesianGrid,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { useApi } from '@/lib/api';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { DashboardSkeleton } from '@/components/loading/Skeleton';
import ErrorState from '@/components/states/ErrorState';
import type { CrmDashboardData } from './types';

interface CrmDashboardViewProps {
  teams: { id: number; name: string }[];
  users: { id: number; name: string }[];
}

/** JSDoc: 17 SQL-backed KPIs and pipeline charts with date/team/user filters. */
export default function CrmDashboardView({ teams, users }: CrmDashboardViewProps) {
  const { api } = useApi();
  const [filters, setFilters] = useState({
    team_id: '',
    user_id: '',
    date_from: '',
    date_to: '',
  });

  const query = useQuery({
    queryKey: ['erp', 'crm', 'dashboard', filters],
    queryFn: async ({ signal }) => {
      const res = await api.get('/api/crm/dashboard', filters, { signal });
      return res?.data as CrmDashboardData;
    },
  });

  if (query.isPending) return <DashboardSkeleton />;
  if (query.isError) {
    return (
      <ErrorState
        message={query.error instanceof Error ? query.error.message : 'Failed to load CRM dashboard'}
        onRetry={() => query.refetch()}
      />
    );
  }

  const kpis = query.data?.kpis;
  const kpiCards = kpis
    ? [
        { label: 'Total Leads', value: kpis.total_leads.toLocaleString() },
        { label: 'Total Opportunities', value: kpis.total_opportunities.toLocaleString() },
        { label: 'Open Opportunities', value: kpis.open_opportunities.toLocaleString() },
        { label: 'Won Opportunities', value: kpis.won_opportunities.toLocaleString() },
        { label: 'Lost Opportunities', value: kpis.lost_opportunities.toLocaleString() },
        { label: 'Pipeline Value', value: `$${kpis.pipeline_value.toLocaleString()}` },
        { label: 'Weighted Pipeline', value: `$${kpis.weighted_pipeline_value.toLocaleString()}` },
        { label: 'Won Revenue', value: `$${kpis.won_revenue.toLocaleString()}` },
        { label: 'Lost Revenue', value: `$${kpis.lost_revenue.toLocaleString()}` },
        { label: 'Conversion Rate', value: `${kpis.conversion_rate}%` },
        { label: 'Win Rate', value: `${kpis.win_rate}%` },
        { label: 'Avg Deal Size', value: `$${kpis.average_deal_size.toLocaleString()}` },
        { label: 'Avg Sales Cycle', value: `${kpis.average_sales_cycle_days}d` },
        { label: 'Active Customers', value: kpis.active_customers.toLocaleString() },
        { label: 'Planned Activities', value: kpis.planned_activities.toLocaleString() },
        { label: 'Overdue Activities', value: kpis.overdue_activities.toLocaleString() },
        { label: 'Completed Activities', value: kpis.completed_activities.toLocaleString() },
      ]
    : [];

  return (
    <div className="space-y-6">
      <Card>
        <CardContent className="flex flex-wrap items-end gap-3 pt-4">
          <div className="min-w-[160px]">
            <label className="mb-1 block text-xs font-medium text-slate-500">Sales Team</label>
            <select
              value={filters.team_id}
              onChange={(e) => setFilters((f) => ({ ...f, team_id: e.target.value }))}
              className="h-9 w-full rounded-md border border-slate-200 bg-white px-2.5 text-sm dark:border-slate-700 dark:bg-slate-900"
            >
              <option value="">All Teams</option>
              {teams.map((t) => (
                <option key={t.id} value={t.id}>{t.name}</option>
              ))}
            </select>
          </div>
          <div className="min-w-[160px]">
            <label className="mb-1 block text-xs font-medium text-slate-500">Salesperson</label>
            <select
              value={filters.user_id}
              onChange={(e) => setFilters((f) => ({ ...f, user_id: e.target.value }))}
              className="h-9 w-full rounded-md border border-slate-200 bg-white px-2.5 text-sm dark:border-slate-700 dark:bg-slate-900"
            >
              <option value="">All Salespeople</option>
              {users.map((u) => (
                <option key={u.id} value={u.id}>{u.name}</option>
              ))}
            </select>
          </div>
          <div>
            <label className="mb-1 block text-xs font-medium text-slate-500">From</label>
            <Input
              type="date"
              value={filters.date_from}
              onChange={(e) => setFilters((f) => ({ ...f, date_from: e.target.value }))}
              className="h-9 w-40"
            />
          </div>
          <div>
            <label className="mb-1 block text-xs font-medium text-slate-500">To</label>
            <Input
              type="date"
              value={filters.date_to}
              onChange={(e) => setFilters((f) => ({ ...f, date_to: e.target.value }))}
              className="h-9 w-40"
            />
          </div>
          <Button
            variant="outline"
            size="sm"
            onClick={() => setFilters({ team_id: '', user_id: '', date_from: '', date_to: '' })}
          >
            Reset
          </Button>
        </CardContent>
      </Card>

      <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
        {kpiCards.map((item) => (
          <Card key={item.label}>
            <CardContent className="p-4">
              <p className="text-xs font-medium text-slate-500 dark:text-slate-400">{item.label}</p>
              <p className="mt-1 text-xl font-bold tabular-nums text-slate-900 dark:text-white">{item.value}</p>
            </CardContent>
          </Card>
        ))}
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle className="text-base">Pipeline Value by Stage</CardTitle>
          </CardHeader>
          <CardContent className="h-72">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={query.data?.pipeline_by_stage ?? []}>
                <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                <XAxis dataKey="name" tick={{ fontSize: 12 }} />
                <YAxis tick={{ fontSize: 12 }} />
                <Tooltip />
                <Bar dataKey="expected_revenue" name="Expected" fill="#0f172a" radius={[4, 4, 0, 0]} />
                <Bar dataKey="weighted_revenue" name="Weighted" fill="#fe4e00" radius={[4, 4, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle className="text-base">Top Lead Sources</CardTitle>
          </CardHeader>
          <CardContent>
            <div className="space-y-2.5">
              {(query.data?.top_sources ?? []).slice(0, 6).map((src) => (
                <div
                  key={src.source_name}
                  className="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-700"
                >
                  <div>
                    <p className="font-medium text-slate-900 dark:text-white">{src.source_name}</p>
                    <p className="text-xs text-slate-500">
                      {src.total_count} leads · {src.converted_count} converted · {src.won_count} won
                    </p>
                  </div>
                  <span className="font-semibold tabular-nums text-emerald-600 dark:text-emerald-400">
                    ${Number(src.won_revenue || 0).toLocaleString()}
                  </span>
                </div>
              ))}
              {(query.data?.top_sources ?? []).length === 0 && (
                <p className="py-8 text-center text-sm text-slate-500">No source attribution data yet.</p>
              )}
            </div>
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
