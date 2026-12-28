import { useMemo, useState, type ChangeEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { useApi } from '@/lib/api';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHeader, TableRow } from '@/components/ui/table';
import { useToast } from '@/components/ui/use-toast';
import { CheckCircle2, Download, FilePlus2, Flag, Plus, Redo2, Sparkles, Upload } from 'lucide-react';
import type { CrmLeadRecord, CrmStageRecord } from './types';

interface LeadsKanbanProps {
  mode: 'lead' | 'opportunity';
  leads: CrmLeadRecord[];
  stages: CrmStageRecord[];
  teams: { id: number; name: string }[];
  users: { id: number; name: string }[];
  lostReasons: { id: number; name: string }[];
  sources: { id: number; name: string }[];
}

/** JSDoc: DB-backed leads/opportunities table with create, duplicate check, bulk actions, CSV and timeline. */
export default function LeadsKanban({
  mode,
  leads,
  stages,
  teams,
  users,
  lostReasons,
  sources,
}: LeadsKanbanProps) {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());
  const [showForm, setShowForm] = useState(false);
  const [bulkUserId, setBulkUserId] = useState('');
  const [selectedLead, setSelectedLead] = useState<CrmLeadRecord | null>(null);
  const [timeline, setTimeline] = useState<Record<string, any>[]>([]);
  const [duplicates, setDuplicates] = useState<CrmLeadRecord[]>([]);
  const [draft, setDraft] = useState({
    name: '',
    partner_name: '',
    contact_name: '',
    email: '',
    phone: '',
    expected_revenue: '',
    team_id: '',
    user_id: '',
    stage_id: '',
    source_id: '',
    auto_assign: false,
  });

  const filtered = useMemo(
    () => leads.filter((l) => l.type === mode),
    [leads, mode]
  );

  const invalidate = () => queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });

  const toggleSelect = (id: number) => {
    setSelectedIds((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  };

  const toggleAll = (e: ChangeEvent<HTMLInputElement>) => {
    setSelectedIds(e.target.checked ? new Set(filtered.map((l) => l.id)) : new Set());
  };

  const checkDuplicates = async () => {
    if (!draft.email && !draft.phone && !draft.partner_name) return;
    try {
      const res = await api.get('/api/crm/leads/duplicates', {
        email: draft.email || undefined,
        phone: draft.phone || undefined,
        partner_name: draft.partner_name || undefined,
      });
      setDuplicates(res?.data ?? []);
    } catch {
      setDuplicates([]);
    }
  };

  const createRecord = async () => {
    if (!draft.name.trim()) {
      toast({ title: 'Title is required', variant: 'destructive' });
      return;
    }
    try {
      await api.post('/api/crm/leads', {
        name: draft.name.trim(),
        type: mode,
        partner_name: draft.partner_name.trim() || null,
        contact_name: draft.contact_name.trim() || null,
        email: draft.email.trim() || null,
        phone: draft.phone.trim() || null,
        expected_revenue: Number(draft.expected_revenue) || 0,
        team_id: draft.team_id ? Number(draft.team_id) : null,
        user_id: draft.user_id ? Number(draft.user_id) : null,
        stage_id: draft.stage_id ? Number(draft.stage_id) : null,
        source_id: draft.source_id ? Number(draft.source_id) : null,
        auto_assign: draft.auto_assign,
      });
      setDraft({
        name: '',
        partner_name: '',
        contact_name: '',
        email: '',
        phone: '',
        expected_revenue: '',
        team_id: '',
        user_id: '',
        stage_id: '',
        source_id: '',
        auto_assign: false,
      });
      setDuplicates([]);
      setShowForm(false);
      await invalidate();
      toast({ title: `${mode === 'lead' ? 'Lead' : 'Opportunity'} created` });
    } catch (err) {
      toast({ title: 'Create failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const runAction = async (action: 'convert' | 'mark-won' | 'mark-lost' | 'restore', lead: CrmLeadRecord) => {
    try {
      if (action === 'mark-lost') {
        const defaultReason = lostReasons[0]?.id;
        if (!defaultReason) {
          toast({ title: 'Configure a Lost Reason first', variant: 'destructive' });
          return;
        }
        await api.post(`/api/crm/leads/${lead.id}/mark-lost`, { lost_reason_id: defaultReason });
      } else {
        await api.post(`/api/crm/leads/${lead.id}/${action}`, {});
      }
      await invalidate();
      toast({ title: `Action "${action}" completed` });
    } catch (err) {
      toast({ title: 'Action failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const runBulkAssign = async () => {
    if (selectedIds.size === 0 || !bulkUserId) {
      toast({ title: 'Select leads and a salesperson', variant: 'destructive' });
      return;
    }
    try {
      await api.post('/api/crm/leads/bulk', {
        action: 'assign',
        lead_ids: Array.from(selectedIds),
        user_id: Number(bulkUserId),
      });
      setSelectedIds(new Set());
      await invalidate();
      toast({ title: 'Leads assigned' });
    } catch (err) {
      toast({ title: 'Bulk assign failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const openTimeline = async (lead: CrmLeadRecord) => {
    setSelectedLead(lead);
    try {
      const res = await api.get(`/api/crm/leads/${lead.id}/timeline`);
      setTimeline(res?.data ?? []);
    } catch {
      setTimeline([]);
    }
  };

  const handleCsvUpload = async (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const form = new FormData();
    form.append('file', file);
    try {
      const res = await api.post('/api/crm/leads/import', form);
      await invalidate();
      toast({ title: `Imported ${res?.data?.created ?? 0} leads` });
    } catch (err) {
      toast({ title: 'CSV import failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
    e.target.value = '';
  };

  const handleCsvExport = async () => {
    try {
      const blob = await api.download('/api/crm/leads/export');
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = 'crm-leads.csv';
      a.click();
      URL.revokeObjectURL(url);
    } catch (err) {
      toast({ title: 'CSV export failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const createQuotation = async (lead: CrmLeadRecord) => {
    try {
      const res = await api.post(`/api/crm/opportunities/${lead.id}/create-quotation`, {});
      await invalidate();
      toast({ title: 'Sales quotation created', description: res?.data?.quotation_number });
    } catch (err) {
      toast({ title: 'Could not create quotation', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  return (
    <div className="space-y-4">
      <Card>
        <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
          <div>
            <CardTitle className="text-base">{mode === 'lead' ? 'Leads' : 'Opportunities'}</CardTitle>
            <p className="text-xs text-slate-500">
              {filtered.length} record(s) · Weighted revenue auto-calculated server-side
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {selectedIds.size > 0 && (
              <div className="flex items-center gap-1.5 rounded-md border border-slate-200 px-2 py-1 dark:border-slate-700">
                <select
                  value={bulkUserId}
                  onChange={(e) => setBulkUserId(e.target.value)}
                  className="bg-transparent text-xs"
                >
                  <option value="">Assign to...</option>
                  {users.map((u) => (
                    <option key={u.id} value={u.id}>{u.name}</option>
                  ))}
                </select>
                <Button size="sm" variant="outline" onClick={runBulkAssign}>Assign ({selectedIds.size})</Button>
              </div>
            )}
            <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-slate-200 px-3 py-1.5 text-xs font-medium hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">
              <Upload className="h-3.5 w-3.5" /> Import CSV
              <input type="file" accept=".csv,text/csv" className="hidden" onChange={handleCsvUpload} />
            </label>
            <Button size="sm" variant="outline" onClick={handleCsvExport}>
              <Download className="mr-1.5 h-3.5 w-3.5" /> Export
            </Button>
            <Button size="sm" onClick={() => setShowForm((v) => !v)}>
              <Plus className="mr-1 h-4 w-4" /> New {mode === 'lead' ? 'Lead' : 'Opportunity'}
            </Button>
          </div>
        </CardHeader>

        {showForm && (
          <CardContent className="border-t border-slate-200 bg-slate-50/70 pt-4 dark:border-slate-700 dark:bg-slate-800/40">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <Input placeholder="Title *" value={draft.name} onChange={(e) => setDraft((d) => ({ ...d, name: e.target.value }))} />
              <Input placeholder="Company / Account" value={draft.partner_name} onBlur={checkDuplicates} onChange={(e) => setDraft((d) => ({ ...d, partner_name: e.target.value }))} />
              <Input placeholder="Contact Name" value={draft.contact_name} onChange={(e) => setDraft((d) => ({ ...d, contact_name: e.target.value }))} />
              <Input placeholder="Email" type="email" value={draft.email} onBlur={checkDuplicates} onChange={(e) => setDraft((d) => ({ ...d, email: e.target.value }))} />
              <Input placeholder="Phone" value={draft.phone} onBlur={checkDuplicates} onChange={(e) => setDraft((d) => ({ ...d, phone: e.target.value }))} />
              <Input placeholder="Expected Revenue" type="number" value={draft.expected_revenue} onChange={(e) => setDraft((d) => ({ ...d, expected_revenue: e.target.value }))} />
              <select
                value={draft.team_id}
                onChange={(e) => setDraft((d) => ({ ...d, team_id: e.target.value }))}
                className="h-9 rounded-md border border-slate-200 bg-white px-2.5 text-sm dark:border-slate-700 dark:bg-slate-900"
              >
                <option value="">Sales Team</option>
                {teams.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
              </select>
              <select
                value={draft.stage_id}
                onChange={(e) => setDraft((d) => ({ ...d, stage_id: e.target.value }))}
                className="h-9 rounded-md border border-slate-200 bg-white px-2.5 text-sm dark:border-slate-700 dark:bg-slate-900"
              >
                <option value="">Stage</option>
                {stages.map((s) => <option key={s.id} value={s.id}>{s.name} ({s.probability}%)</option>)}
              </select>
              <select
                value={draft.source_id}
                onChange={(e) => setDraft((d) => ({ ...d, source_id: e.target.value }))}
                className="h-9 rounded-md border border-slate-200 bg-white px-2.5 text-sm dark:border-slate-700 dark:bg-slate-900"
              >
                <option value="">Source</option>
                {sources.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
              </select>
              <label className="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
                <input
                  type="checkbox"
                  checked={draft.auto_assign}
                  onChange={(e) => setDraft((d) => ({ ...d, auto_assign: e.target.checked }))}
                />
                Auto-assign via team rules
              </label>
            </div>
            {duplicates.length > 0 && (
              <div className="mt-3 rounded-md border border-amber-300 bg-amber-50 p-2.5 text-xs text-amber-800 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200">
                Potential duplicate(s) found: {duplicates.map((d) => `${d.name} (${d.reference ?? d.id})`).join(', ')}
              </div>
            )}
            <div className="mt-3 flex justify-end gap-2">
              <Button variant="outline" size="sm" onClick={() => setShowForm(false)}>Cancel</Button>
              <Button size="sm" onClick={createRecord}>Save</Button>
            </div>
          </CardContent>
        )}

        <CardContent className="p-0">
          <Table>
            <TableHeader>
              <TableRow>
                <th className="w-8 px-3"><input type="checkbox" onChange={toggleAll} /></th>
                <th className="px-3 py-2 text-left text-xs font-medium text-slate-500">Ref / Title</th>
                <th className="px-3 py-2 text-left text-xs font-medium text-slate-500">Account / Contact</th>
                <th className="px-3 py-2 text-left text-xs font-medium text-slate-500">Stage</th>
                <th className="px-3 py-2 text-right text-xs font-medium text-slate-500">Expected</th>
                <th className="px-3 py-2 text-right text-xs font-medium text-slate-500">Weighted</th>
                <th className="px-3 py-2 text-left text-xs font-medium text-slate-500">Owner</th>
                <th className="px-3 py-2 text-right text-xs font-medium text-slate-500">Actions</th>
              </TableRow>
            </TableHeader>
            <TableBody>
              {filtered.map((lead) => (
                <TableRow key={lead.id} className="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50" onClick={() => openTimeline(lead)}>
                  <TableCell onClick={(e) => e.stopPropagation()}>
                    <input type="checkbox" checked={selectedIds.has(lead.id)} onChange={() => toggleSelect(lead.id)} />
                  </TableCell>
                  <TableCell>
                    <div className="font-medium text-slate-900 dark:text-white">{lead.name}</div>
                    <div className="font-mono text-[11px] text-slate-400">{lead.reference ?? `#${lead.id}`}</div>
                  </TableCell>
                  <TableCell className="text-xs">
                    <div className="font-medium">{lead.partner_name || '—'}</div>
                    <div className="text-slate-500">{lead.contact_name || lead.email || lead.phone || ''}</div>
                  </TableCell>
                  <TableCell>
                    <Badge variant="outline">{lead.stage?.name || lead.status}</Badge>
                  </TableCell>
                  <TableCell className="text-right font-medium tabular-nums">
                    ${Number(lead.expected_revenue || 0).toLocaleString()}
                  </TableCell>
                  <TableCell className="text-right text-xs tabular-nums text-slate-500">
                    ${Number(lead.weighted_revenue || 0).toLocaleString()} ({Number(lead.probability || 0)}%)
                  </TableCell>
                  <TableCell className="text-xs text-slate-600 dark:text-slate-300">
                    {lead.user?.name || 'Unassigned'}
                  </TableCell>
                  <TableCell className="text-right" onClick={(e) => e.stopPropagation()}>
                    <div className="inline-flex items-center gap-1">
                      {mode === 'lead' && (
                        <Button size="sm" variant="outline" title="Convert to Opportunity" onClick={() => runAction('convert', lead)}>
                          <Sparkles className="h-3.5 w-3.5" />
                        </Button>
                      )}
                      <Button size="sm" variant="outline" title="Mark Won" onClick={() => runAction('mark-won', lead)}>
                        <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" />
                      </Button>
                      <Button size="sm" variant="outline" title="Mark Lost" onClick={() => runAction('mark-lost', lead)}>
                        <Flag className="h-3.5 w-3.5 text-rose-600" />
                      </Button>
                      {mode === 'opportunity' && lead.won_status === 'won' && (
                        <Button size="sm" variant="outline" title="Create Sales Quotation" onClick={() => createQuotation(lead)}>
                          <FilePlus2 className="h-3.5 w-3.5 text-blue-600" />
                        </Button>
                      )}
                      {(!lead.active || lead.status === 'lost') && (
                        <Button size="sm" variant="outline" title="Reopen" onClick={() => runAction('restore', lead)}>
                          <Redo2 className="h-3.5 w-3.5" />
                        </Button>
                      )}
                    </div>
                  </TableCell>
                </TableRow>
              ))}
              {filtered.length === 0 && (
                <TableRow>
                  <TableCell colSpan={8} className="py-10 text-center text-sm text-slate-500">
                    No {mode === 'lead' ? 'leads' : 'opportunities'} found.
                  </TableCell>
                </TableRow>
              )}
            </TableBody>
          </Table>
        </CardContent>
      </Card>

      {selectedLead && (
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <CardTitle className="text-sm">
              Timeline: {selectedLead.name} ({selectedLead.reference})
            </CardTitle>
            <Button size="sm" variant="outline" onClick={() => setSelectedLead(null)}>Close</Button>
          </CardHeader>
          <CardContent className="space-y-2">
            {timeline.map((ev, idx) => (
              <div key={`${ev.kind}-${ev.id}-${idx}`} className="flex items-start justify-between rounded-md border border-slate-200 px-3 py-2 text-xs dark:border-slate-700">
                <div>
                  <span className="font-semibold text-slate-900 dark:text-white">{ev.title}</span>
                  {ev.body && <p className="text-slate-500">{ev.body}</p>}
                  {ev.actor && <p className="text-[11px] text-slate-400">By {ev.actor}</p>}
                </div>
                <span className="font-mono text-[11px] text-slate-400">{ev.occurred_at?.slice(0, 16)}</span>
              </div>
            ))}
            {timeline.length === 0 && <p className="text-xs text-slate-500">No history events recorded yet.</p>}
          </CardContent>
        </Card>
      )}
    </div>
  );
}
