import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { useApi } from '@/lib/api';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useToast } from '@/components/ui/use-toast';
import { Pencil, Plus, Trash2 } from 'lucide-react';

interface SectionProps {
  teams: { id: number; name: string }[];
  users: { id: number; name: string }[];
}

/** Database-backed reporting (SQL aggregates) with date/team/user filters. */
/** JSDoc: SQL-backed CRM reporting (pipeline, sources, campaigns, team/salesperson, lost, activity). */
export function CrmReportsView({ teams, users }: SectionProps) {
  const { api } = useApi();
  const [filters, setFilters] = useState({ date_from: '', date_to: '', team_id: '', user_id: '' });

  const query = useQuery({
    queryKey: ['erp', 'crm', 'reports', filters],
    queryFn: async ({ signal }) => (await api.get('/api/crm/reports', filters, { signal }))?.data,
  });

  const data = query.data;
  const kpis = data?.dashboard?.kpis;

  return (
    <div className="space-y-4">
      <Card>
        <CardHeader className="flex flex-row flex-wrap items-center gap-3">
          <CardTitle className="text-base">Reports & Analytics</CardTitle>
          <div className="ml-auto flex flex-wrap gap-2">
            <Input type="date" aria-label="From date" value={filters.date_from} onChange={(e) => setFilters({ ...filters, date_from: e.target.value })} className="h-8 w-36 text-xs" />
            <Input type="date" aria-label="To date" value={filters.date_to} onChange={(e) => setFilters({ ...filters, date_to: e.target.value })} className="h-8 w-36 text-xs" />
            <select value={filters.team_id} onChange={(e) => setFilters({ ...filters, team_id: e.target.value })} className="h-8 rounded-md border border-slate-200 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-900">
              <option value="">All teams</option>
              {teams.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
            </select>
            <select value={filters.user_id} onChange={(e) => setFilters({ ...filters, user_id: e.target.value })} className="h-8 rounded-md border border-slate-200 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-900">
              <option value="">All users</option>
              {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
            </select>
          </div>
        </CardHeader>
        <CardContent>
          {query.isPending && <p className="text-sm text-slate-500">Loading reports…</p>}
          {query.isError && <p className="text-sm text-red-600">Failed to load reports.</p>}
          {kpis && (
            <>
              <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                {[
                  ['Conversion Rate', `${kpis.conversion_rate}%`],
                  ['Win Rate', `${kpis.win_rate}%`],
                  ['Weighted Pipeline', kpis.weighted_pipeline_value.toLocaleString()],
                  ['Avg Sales Cycle', `${kpis.average_sales_cycle_days} days`],
                ].map(([label, value]) => (
                  <div key={label} className="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                    <div className="text-xs text-slate-500">{label}</div>
                    <div className="text-lg font-semibold">{value}</div>
                  </div>
                ))}
              </div>
              <div className="h-56 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <BarChart data={data.pipeline ?? []}>
                    <CartesianGrid strokeDasharray="3 3" />
                    <XAxis dataKey="name" fontSize={11} />
                    <YAxis fontSize={11} />
                    <Tooltip />
                    <Bar dataKey="expected_revenue" fill="#FE4E00" name="Expected" />
                    <Bar dataKey="weighted_revenue" fill="#3b82f6" name="Weighted" />
                  </BarChart>
                </ResponsiveContainer>
              </div>
              <div className="mt-4 grid gap-4 lg:grid-cols-2">
                <DataTable title="By Source" rows={data.by_source ?? []} columns={[
                  ['source_name', 'Source'], ['total_count', 'Leads'], ['converted_count', 'Converted'], ['won_revenue', 'Won Revenue'],
                ]} />
                <DataTable title="By Salesperson" rows={data.by_salesperson ?? []} columns={[
                  ['salesperson', 'Salesperson'], ['total_records', 'Records'], ['won_count', 'Won'], ['won_revenue', 'Won Revenue'],
                ]} />
              </div>
            </>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

/** Sources, mediums and campaigns with UTM attribution. */
/** JSDoc: Source/campaign/medium attribution configuration for lead capture. */
export function CrmSourcesView() {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [draft, setDraft] = useState({ name: '', code: '', budget: '' });
  const [kind, setKind] = useState<'sources' | 'mediums' | 'campaigns'>('sources');

  const config = useQuery({
    queryKey: ['erp', 'crm', 'configuration'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/configuration', {}, { signal }))?.data,
  });
  const reports = useQuery({
    queryKey: ['erp', 'crm', 'reports', 'attribution'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/reports', {}, { signal }))?.data,
  });

  const save = async () => {
    if (!draft.name.trim()) return;
    try {
      const path = kind === 'sources' ? '/api/crm/sources' : kind === 'mediums' ? '/api/crm/mediums' : '/api/crm/campaigns';
      const payload: Record<string, any> = { name: draft.name.trim(), code: draft.code.trim() || draft.name.trim().toLowerCase().replace(/\s+/g, '-') };
      if (kind === 'campaigns' && draft.budget) payload.budget = Number(draft.budget);
      await api.post(path, payload);
      setDraft({ name: '', code: '', budget: '' });
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
      toast({ title: `${kind.slice(0, -1)} created` });
    } catch (err) {
      toast({ title: 'Could not create', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const items = (config.data?.[kind] ?? []) as Record<string, any>[];

  return (
    <div className="space-y-4">
      <Card>
        <CardHeader className="flex flex-row flex-wrap items-center gap-2">
          <CardTitle className="text-base">Sources, Campaigns & Attribution</CardTitle>
          <div className="ml-auto flex gap-1">
            {(['sources', 'mediums', 'campaigns'] as const).map((k) => (
              <Button key={k} size="sm" variant={kind === k ? 'primary' : 'outline'} onClick={() => setKind(k)}>
                {k[0].toUpperCase() + k.slice(1)}
              </Button>
            ))}
          </div>
        </CardHeader>
        <CardContent className="space-y-4">
          <div className="flex flex-wrap gap-2">
            <Input placeholder="Name" value={draft.name} onChange={(e) => setDraft({ ...draft, name: e.target.value })} className="h-9 w-48 text-xs" />
            <Input placeholder="Code (optional)" value={draft.code} onChange={(e) => setDraft({ ...draft, code: e.target.value })} className="h-9 w-40 text-xs" />
            {kind === 'campaigns' && <Input type="number" placeholder="Budget" value={draft.budget} onChange={(e) => setDraft({ ...draft, budget: e.target.value })} className="h-9 w-32 text-xs" />}
            <Button size="sm" onClick={save}><Plus className="mr-1 h-3.5 w-3.5" /> Add</Button>
          </div>
          <Table>
            <TableHeader><TableRow><TableHead>Name</TableHead><TableHead>Code</TableHead><TableHead>Status</TableHead></TableRow></TableHeader>
            <TableBody>
              {items.map((item) => (
                <TableRow key={item.id}>
                  <TableCell className="font-medium">{item.name}</TableCell>
                  <TableCell>{item.code}</TableCell>
                  <TableCell><Badge variant={item.active ? 'default' : 'secondary'}>{item.active ? 'Active' : 'Inactive'}</Badge></TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
          <DataTable title="Campaign Performance" rows={reports.data?.by_campaign ?? []} columns={[
            ['campaign_name', 'Campaign'], ['total_count', 'Records'], ['won_count', 'Won'], ['won_revenue', 'Won Revenue'],
          ]} />
        </CardContent>
      </Card>
    </div>
  );
}

/** Lost opportunity analysis, lost reason configuration and reopen actions. */
/** JSDoc: Lost-opportunity archive with reason analytics and restore action. */
export function CrmLostView({ users }: { users: { id: number; name: string }[] }) {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [reason, setReason] = useState('');

  const reports = useQuery({
    queryKey: ['erp', 'crm', 'reports', 'lost'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/reports', {}, { signal }))?.data,
  });
  const config = useQuery({
    queryKey: ['erp', 'crm', 'configuration'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/configuration', {}, { signal }))?.data,
  });
  const lostLeads = useQuery({
    queryKey: ['erp', 'crm', 'lost-leads'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/leads', { won_status: 'lost', per_page: 50 }, { signal }))?.data?.data ?? [],
  });

  const addReason = async () => {
    if (!reason.trim()) return;
    try {
      await api.post('/api/crm/lost-reasons', { name: reason.trim() });
      setReason('');
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
      toast({ title: 'Lost reason added' });
    } catch (err) {
      toast({ title: 'Could not add reason', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const reopen = async (id: number) => {
    try {
      await api.post(`/api/crm/leads/${id}/restore`, {});
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
      toast({ title: 'Opportunity reopened' });
    } catch (err) {
      toast({ title: 'Could not reopen', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  return (
    <div className="space-y-4">
      <DataTable title="Lost Revenue by Reason" rows={reports.data?.lost_analysis ?? []} columns={[
        ['reason', 'Reason'], ['lost_count', 'Lost Deals'], ['lost_revenue', 'Lost Revenue'],
      ]} />
      <Card>
        <CardHeader><CardTitle className="text-base">Lost Opportunities</CardTitle></CardHeader>
        <CardContent>
          <Table>
            <TableHeader><TableRow><TableHead>Name</TableHead><TableHead>Reason</TableHead><TableHead>Revenue</TableHead><TableHead>Action</TableHead></TableRow></TableHeader>
            <TableBody>
              {(lostLeads.data ?? []).map((lead: Record<string, any>) => (
                <TableRow key={lead.id}>
                  <TableCell className="font-medium">{lead.name}</TableCell>
                  <TableCell>{lead.lost_reason?.name ?? '—'}</TableCell>
                  <TableCell>{lead.expected_revenue}</TableCell>
                  <TableCell><Button size="sm" variant="outline" onClick={() => reopen(lead.id)}>Reopen</Button></TableCell>
                </TableRow>
              ))}
              {(lostLeads.data ?? []).length === 0 && <TableRow><TableCell colSpan={4} className="text-center text-sm text-slate-500">No lost opportunities.</TableCell></TableRow>}
            </TableBody>
          </Table>
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle className="text-base">Lost Reasons Configuration</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <div className="flex gap-2">
            <Input placeholder="New lost reason" value={reason} onChange={(e) => setReason(e.target.value)} className="h-9 w-64 text-xs" />
            <Button size="sm" onClick={addReason}><Plus className="mr-1 h-3.5 w-3.5" /> Add</Button>
          </div>
          <div className="flex flex-wrap gap-2">
            {(config.data?.lost_reasons ?? []).map((r: Record<string, any>) => <Badge key={r.id} variant="secondary">{r.name}</Badge>)}
          </div>
        </CardContent>
      </Card>
    </div>
  );
}

const DICTIONARIES = [
  { key: 'lost_reasons', label: 'Lost Reasons', path: '/api/crm/lost-reasons', needsCode: false },
  { key: 'sources', label: 'Sources', path: '/api/crm/sources', needsCode: true },
  { key: 'mediums', label: 'Mediums', path: '/api/crm/mediums', needsCode: true },
  { key: 'campaigns', label: 'Campaigns', path: '/api/crm/campaigns', needsCode: true },
  { key: 'activity_types', label: 'Activity Types', path: '/api/crm/activity-types', needsCategory: true },
  { key: 'tags', label: 'Tags', path: '/api/crm/tags', needsCode: false },
] as const;

/** JSDoc: CRM configuration (stages, team restrictions, dictionaries, and audit trail). */
export function CrmConfigurationView() {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [stage, setStage] = useState({ name: '', sequence: '60', probability: '60', is_won: false });
  const [stageTeamSelections, setStageTeamSelections] = useState<Record<number, string>>({});

  const config = useQuery({
    queryKey: ['erp', 'crm', 'configuration'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/configuration', {}, { signal }))?.data,
  });
  const teams = useQuery({
    queryKey: ['erp', 'crm', 'teams'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/teams', {}, { signal }))?.data ?? [],
  });
  const audit = useQuery({
    queryKey: ['erp', 'crm', 'audit-logs'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/audit-logs', {}, { signal }))?.data?.data ?? [],
  });

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
  const fail = (err: unknown, title: string) =>
    toast({ title, description: err instanceof Error ? err.message : undefined, variant: 'destructive' });

  const saveStage = async () => {
    if (!stage.name.trim()) return;
    try {
      await api.post('/api/crm/stages', {
        name: stage.name.trim(),
        sequence: Number(stage.sequence),
        probability: Number(stage.probability),
        is_won: stage.is_won,
      });
      setStage({ name: '', sequence: '60', probability: '60', is_won: false });
      await refresh();
      toast({ title: 'Stage created' });
    } catch (err) { fail(err, 'Could not create stage'); }
  };

  const attachStageTeam = async (stageId: number) => {
    const teamId = stageTeamSelections[stageId];
    if (!teamId) return;
    try {
      await api.post(`/api/crm/stages/${stageId}/teams`, { team_id: Number(teamId) });
      setStageTeamSelections((prev) => ({ ...prev, [stageId]: '' }));
      await refresh();
      toast({ title: 'Stage team restriction added' });
    } catch (err) { fail(err, 'Could not restrict stage'); }
  };

  const detachStageTeam = async (stageId: number, teamId: number) => {
    try {
      await api.delete(`/api/crm/stages/${stageId}/teams/${teamId}`);
      await refresh();
      toast({ title: 'Stage team restriction removed' });
    } catch (err) { fail(err, 'Could not remove restriction'); }
  };

  const stages = (config.data?.stages ?? []) as Record<string, any>[];
  const teamList = (teams.data ?? []) as Record<string, any>[];

  return (
    <div className="space-y-4">
      <Card>
        <CardHeader><CardTitle className="text-base">Pipeline Stages</CardTitle></CardHeader>
        <CardContent className="space-y-4">
          <Table>
            <TableHeader><TableRow><TableHead>Sequence</TableHead><TableHead>Stage</TableHead><TableHead>Probability</TableHead><TableHead>Won</TableHead><TableHead>Team Restrictions</TableHead></TableRow></TableHeader>
            <TableBody>
              {stages.map((s: Record<string, any>) => {
                const attached = (s.teams ?? []) as Record<string, any>[];
                const attachedIds = new Set(attached.map((t) => Number(t.id)));
                return (
                  <TableRow key={s.id}>
                    <TableCell>{s.sequence}</TableCell>
                    <TableCell className="font-medium">{s.name}</TableCell>
                    <TableCell>{s.probability}%</TableCell>
                    <TableCell>{s.is_won ? <Badge>Won</Badge> : '—'}</TableCell>
                    <TableCell>
                      <div className="flex flex-wrap items-center gap-1">
                        {attached.map((t) => (
                          <Badge key={t.id} variant="outline" className="gap-1">
                            {t.name}
                            <button type="button" aria-label={`Remove ${t.name}`} onClick={() => detachStageTeam(s.id, t.id)} className="text-slate-500 hover:text-rose-600">×</button>
                          </Badge>
                        ))}
                        <select
                          value={stageTeamSelections[s.id] ?? ''}
                          onChange={(e) => setStageTeamSelections((prev) => ({ ...prev, [s.id]: e.target.value }))}
                          className="h-7 rounded border border-slate-200 bg-white px-1 text-xs dark:border-slate-700 dark:bg-slate-900"
                        >
                          <option value="">+ Restrict to team</option>
                          {teamList.filter((t) => !attachedIds.has(Number(t.id))).map((t) => (
                            <option key={t.id} value={t.id}>{t.name}</option>
                          ))}
                        </select>
                        {stageTeamSelections[s.id] && (
                          <Button size="sm" variant="outline" className="h-7 px-2 text-xs" onClick={() => attachStageTeam(s.id)}>Add</Button>
                        )}
                      </div>
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
          <div className="flex flex-wrap items-center gap-2">
            <Input placeholder="Stage name" value={stage.name} onChange={(e) => setStage({ ...stage, name: e.target.value })} className="h-9 w-40 text-xs" />
            <Input type="number" placeholder="Sequence" value={stage.sequence} onChange={(e) => setStage({ ...stage, sequence: e.target.value })} className="h-9 w-24 text-xs" />
            <Input type="number" placeholder="Probability %" value={stage.probability} onChange={(e) => setStage({ ...stage, probability: e.target.value })} className="h-9 w-28 text-xs" />
            <label className="flex items-center gap-1 text-xs"><input type="checkbox" checked={stage.is_won} onChange={(e) => setStage({ ...stage, is_won: e.target.checked })} /> Won stage</label>
            <Button size="sm" onClick={saveStage}><Plus className="mr-1 h-3.5 w-3.5" /> Add stage</Button>
          </div>
        </CardContent>
      </Card>

      <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
        {DICTIONARIES.map((dict) => (
          <DictionaryEditor
            key={dict.key}
            title={dict.label}
            items={(config.data?.[dict.key] ?? []) as Record<string, any>[]}
            needsCode={'needsCode' in dict && dict.needsCode}
            needsCategory={'needsCategory' in dict && dict.needsCategory}
            onCreate={async (payload) => {
              await api.post(dict.path, payload);
              await refresh();
              toast({ title: `${dict.label} entry added` });
            }}
            onUpdate={async (id, payload) => {
              await api.put(`${dict.path}/${id}`, payload);
              await refresh();
              toast({ title: `${dict.label} entry updated` });
            }}
            onDelete={async (id) => {
              await api.delete(`${dict.path}/${id}`);
              await refresh();
              toast({ title: `${dict.label} entry deleted` });
            }}
            onError={fail}
          />
        ))}
      </div>

      <Card>
        <CardHeader><CardTitle className="text-base">Recent CRM Audit Trail</CardTitle></CardHeader>
        <CardContent>
          <Table>
            <TableHeader><TableRow><TableHead>Action</TableHead><TableHead>Entity</TableHead><TableHead>User</TableHead><TableHead>When</TableHead></TableRow></TableHeader>
            <TableBody>
              {(audit.data ?? []).slice(0, 15).map((log: Record<string, any>) => (
                <TableRow key={log.id}>
                  <TableCell className="font-medium">{log.action}</TableCell>
                  <TableCell>{log.entity_type} #{log.entity_id ?? '—'}</TableCell>
                  <TableCell>{log.user?.name ?? 'System'}</TableCell>
                  <TableCell>{log.created_at ? new Date(log.created_at).toLocaleString() : '—'}</TableCell>
                </TableRow>
              ))}
              {(audit.data ?? []).length === 0 && <TableRow><TableCell colSpan={4} className="text-center text-sm text-slate-500">No audit entries yet.</TableCell></TableRow>}
            </TableBody>
          </Table>
        </CardContent>
      </Card>
    </div>
  );
}

interface DictionaryEditorProps {
  title: string;
  items: Record<string, any>[];
  needsCode?: boolean;
  needsCategory?: boolean;
  onCreate: (payload: Record<string, any>) => Promise<void>;
  onUpdate: (id: number, payload: Record<string, any>) => Promise<void>;
  onDelete: (id: number) => Promise<void>;
  onError: (err: unknown, title: string) => void;
}

/** JSDoc: Create, rename and delete CRM dictionary entries (lost reasons, UTM, activity types, tags). */
function DictionaryEditor({ title, items, needsCode, needsCategory, onCreate, onUpdate, onDelete, onError }: DictionaryEditorProps) {
  const [name, setName] = useState('');
  const [code, setCode] = useState('');
  const [category, setCategory] = useState('call');
  const [editingId, setEditingId] = useState<number | null>(null);
  const [editName, setEditName] = useState('');
  const [editCode, setEditCode] = useState('');

  const create = async () => {
    if (!name.trim() || (needsCode && !code.trim())) return;
    try {
      await onCreate({
        name: name.trim(),
        ...(needsCode ? { code: code.trim() } : {}),
        ...(needsCategory ? { category } : {}),
      });
      setName('');
      setCode('');
    } catch (err) { onError(err, `Could not add ${title.toLowerCase()}`); }
  };

  const saveEdit = async (id: number) => {
    if (!editName.trim()) return;
    try {
      await onUpdate(id, {
        name: editName.trim(),
        ...(needsCode && editCode.trim() ? { code: editCode.trim() } : {}),
      });
      setEditingId(null);
    } catch (err) { onError(err, `Could not update ${title.toLowerCase()}`); }
  };

  const remove = async (id: number) => {
    try { await onDelete(id); } catch (err) { onError(err, `Could not delete ${title.toLowerCase()}`); }
  };

  return (
    <Card>
      <CardHeader><CardTitle className="text-sm">{title}</CardTitle></CardHeader>
      <CardContent className="space-y-3">
        <div className="flex flex-wrap items-center gap-2">
          <Input placeholder="Name" value={name} onChange={(e) => setName(e.target.value)} className="h-8 w-32 text-xs" />
          {needsCode && <Input placeholder="Code" value={code} onChange={(e) => setCode(e.target.value)} className="h-8 w-24 text-xs" />}
          {needsCategory && (
            <select value={category} onChange={(e) => setCategory(e.target.value)} className="h-8 rounded-md border border-slate-200 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-900">
              {['call', 'email', 'meeting', 'todo', 'followup', 'custom'].map((c) => <option key={c} value={c}>{c}</option>)}
            </select>
          )}
          <Button size="sm" variant="outline" className="h-8" onClick={create} disabled={!name.trim() || (needsCode && !code.trim())}>
            <Plus className="mr-1 h-3.5 w-3.5" /> Add
          </Button>
        </div>
        <div className="max-h-44 space-y-1 overflow-y-auto">
          {items.map((item) => (
            <div key={item.id} className="flex flex-wrap items-center justify-between gap-2 rounded border border-slate-200 px-2 py-1 text-xs dark:border-slate-700">
              {editingId === item.id ? (
                <div className="flex flex-1 items-center gap-1">
                  <Input value={editName} onChange={(e) => setEditName(e.target.value)} className="h-7 w-28 text-xs" />
                  {needsCode && <Input value={editCode} onChange={(e) => setEditCode(e.target.value)} className="h-7 w-20 text-xs" placeholder="Code" />}
                  <Button size="sm" className="h-7 px-2 text-xs" onClick={() => saveEdit(item.id)}>Save</Button>
                  <Button size="sm" variant="ghost" className="h-7 px-2 text-xs" onClick={() => setEditingId(null)}>Cancel</Button>
                </div>
              ) : (
                <>
                  <span className="font-medium text-slate-900 dark:text-white">
                    {item.name}{item.code ? <span className="ml-1 text-slate-500">({item.code})</span> : null}
                    {item.category ? <span className="ml-1 text-slate-500">· {item.category}</span> : null}
                  </span>
                  <div className="flex items-center gap-1">
                    <Button size="sm" variant="ghost" className="h-7 px-1.5" aria-label={`Edit ${item.name}`} onClick={() => {
                      setEditingId(item.id);
                      setEditName(item.name ?? '');
                      setEditCode(item.code ?? '');
                    }}>
                      <Pencil className="h-3 w-3" />
                    </Button>
                    <Button size="sm" variant="ghost" className="h-7 px-1.5" aria-label={`Delete ${item.name}`} onClick={() => remove(item.id)}>
                      <Trash2 className="h-3 w-3 text-rose-600" />
                    </Button>
                  </div>
                </>
              )}
            </div>
          ))}
          {items.length === 0 && <p className="text-xs text-slate-500">No entries.</p>}
        </div>
      </CardContent>
    </Card>
  );
}

function DataTable({ title, rows, columns }: { title: string; rows: Record<string, any>[]; columns: [string, string][] }) {
  return (
    <Card>
      <CardHeader><CardTitle className="text-sm">{title}</CardTitle></CardHeader>
      <CardContent>
        <Table>
          <TableHeader><TableRow>{columns.map(([, label]) => <TableHead key={label}>{label}</TableHead>)}</TableRow></TableHeader>
          <TableBody>
            {rows.map((row, idx) => (
              <TableRow key={idx}>{columns.map(([key]) => <TableCell key={key}>{row[key] ?? '—'}</TableCell>)}</TableRow>
            ))}
            {rows.length === 0 && <TableRow><TableCell colSpan={columns.length} className="text-center text-xs text-slate-500">No data</TableCell></TableRow>}
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  );
}
