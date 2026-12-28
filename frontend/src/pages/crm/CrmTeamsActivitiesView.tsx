import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useApi } from '@/lib/api';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useToast } from '@/components/ui/use-toast';
import { cn } from '@/lib/utils';
import { CalendarClock, Check, Download, Paperclip, Plus, Trash2, Users } from 'lucide-react';

/** JSDoc: Sales team configuration, targets, member quotas, and assignment rules. */
export function CrmTeamsView({ users }: { users: { id: number; name: string }[] }) {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [name, setName] = useState('');
  const [leaderId, setLeaderId] = useState('');
  const [selectedTeamId, setSelectedTeamId] = useState<number | null>(null);
  const [memberUserId, setMemberUserId] = useState('');
  const [memberMax, setMemberMax] = useState('30');
  const [ruleName, setRuleName] = useState('');
  const [ruleMode, setRuleMode] = useState('least_loaded');

  const teamsQuery = useQuery({
    queryKey: ['erp', 'crm', 'teams'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/teams', {}, { signal }))?.data ?? [],
  });
  const membersQuery = useQuery({
    queryKey: ['erp', 'crm', 'team-members', selectedTeamId],
    enabled: selectedTeamId !== null,
    queryFn: async ({ signal }) => (await api.get(`/api/crm/teams/${selectedTeamId}/members`, {}, { signal }))?.data?.data ?? [],
  });
  const rulesQuery = useQuery({
    queryKey: ['erp', 'crm', 'assignment-rules'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/assignment-rules', {}, { signal }))?.data?.data ?? [],
  });

  const refresh = async () => queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
  const fail = (err: unknown, title: string) => toast({ title, description: err instanceof Error ? err.message : undefined, variant: 'destructive' });

  const createTeam = async () => {
    if (!name.trim()) return;
    try {
      await api.post('/api/crm/teams', { name: name.trim(), leader_id: leaderId ? Number(leaderId) : null });
      setName('');
      setLeaderId('');
      await refresh();
      toast({ title: 'Sales team created' });
    } catch (err) { fail(err, 'Failed'); }
  };

  const addMember = async () => {
    if (!selectedTeamId || !memberUserId) return;
    try {
      await api.post(`/api/crm/teams/${selectedTeamId}/members`, {
        user_id: Number(memberUserId),
        assignment_max: Number(memberMax) || 0,
      });
      setMemberUserId('');
      await refresh();
      toast({ title: 'Team member added' });
    } catch (err) { fail(err, 'Could not add member'); }
  };

  const toggleOptOut = async (m: Record<string, any>) => {
    if (!selectedTeamId) return;
    try {
      await api.put(`/api/crm/teams/${selectedTeamId}/members/${m.id}`, { assignment_optout: !m.assignment_optout });
      await refresh();
    } catch (err) { fail(err, 'Could not update member'); }
  };

  const removeMember = async (m: Record<string, any>) => {
    if (!selectedTeamId) return;
    try {
      await api.delete(`/api/crm/teams/${selectedTeamId}/members/${m.id}`);
      await refresh();
      toast({ title: 'Team member removed' });
    } catch (err) { fail(err, 'Could not remove member'); }
  };

  const createRule = async () => {
    if (!ruleName.trim()) return;
    try {
      await api.post('/api/crm/assignment-rules', {
        name: ruleName.trim(),
        team_id: selectedTeamId ?? undefined,
        assignment_mode: ruleMode,
      });
      setRuleName('');
      await refresh();
      toast({ title: 'Assignment rule created' });
    } catch (err) { fail(err, 'Could not create rule'); }
  };

  const removeRule = async (id: number) => {
    try {
      await api.delete(`/api/crm/assignment-rules/${id}`);
      await refresh();
      toast({ title: 'Assignment rule deleted' });
    } catch (err) { fail(err, 'Could not delete rule'); }
  };

  const teams = (teamsQuery.data ?? []) as Record<string, any>[];
  const members = (membersQuery.data ?? []) as Record<string, any>[];
  const rules = (rulesQuery.data ?? []) as Record<string, any>[];
  const memberUserIds = new Set(members.map((m) => Number(m.user_id)));
  const selectedTeam = teams.find((t) => t.id === selectedTeamId);

  return (
    <div className="space-y-4">
      <Card>
        <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
          <CardTitle className="text-base">Sales Teams</CardTitle>
          <div className="flex flex-wrap items-center gap-2">
            <Input placeholder="New team name" value={name} onChange={(e) => setName(e.target.value)} className="h-9 w-44" />
            <select value={leaderId} onChange={(e) => setLeaderId(e.target.value)} className="h-9 rounded-md border border-slate-200 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-900">
              <option value="">Team Leader</option>
              {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
            </select>
            <Button size="sm" onClick={createTeam}><Plus className="mr-1 h-4 w-4" /> Add Team</Button>
          </div>
        </CardHeader>
        <CardContent className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
          {teams.map((t) => (
            <button
              key={t.id}
              type="button"
              onClick={() => setSelectedTeamId(t.id === selectedTeamId ? null : t.id)}
              className={cn(
                'rounded-lg border p-4 text-left transition',
                t.id === selectedTeamId
                  ? 'border-[#FE4E00] bg-orange-50/60 dark:bg-orange-950/20'
                  : 'border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800/50'
              )}
            >
              <div className="flex items-center justify-between">
                <h4 className="font-semibold text-slate-900 dark:text-white">{t.name}</h4>
                <Badge variant="outline">{t.leads_count ?? 0} deals</Badge>
              </div>
              <p className="mt-1 text-xs text-slate-500">Leader: {t.leader?.name || 'Unassigned'}</p>
              <p className="mt-1 flex items-center gap-1 text-xs text-slate-500"><Users className="h-3 w-3" /> Members: {t.members?.length ?? 0} · click to manage</p>
            </button>
          ))}
          {teams.length === 0 && <p className="text-sm text-slate-500">No sales teams yet.</p>}
        </CardContent>
      </Card>

      {selectedTeam && (
        <Card>
          <CardHeader><CardTitle className="text-base">Members & Assignment Quota — {selectedTeam.name}</CardTitle></CardHeader>
          <CardContent className="space-y-3">
            <div className="flex flex-wrap items-center gap-2">
              <select value={memberUserId} onChange={(e) => setMemberUserId(e.target.value)} className="h-9 rounded-md border border-slate-200 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-900">
                <option value="">Select salesperson</option>
                {users.filter((u) => !memberUserIds.has(u.id)).map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
              </select>
              <Input type="number" min={0} value={memberMax} onChange={(e) => setMemberMax(e.target.value)} className="h-9 w-28 text-xs" aria-label="Max leads" />
              <Button size="sm" onClick={addMember} disabled={!memberUserId}><Plus className="mr-1 h-3.5 w-3.5" /> Add Member</Button>
            </div>
            <div className="space-y-2">
              {members.map((m) => (
                <div key={m.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700">
                  <div>
                    <span className="font-medium text-slate-900 dark:text-white">{m.user?.name || `User #${m.user_id}`}</span>
                    <span className="ml-2 text-slate-500">Max {m.assignment_max ?? 0} leads</span>
                  </div>
                  <div className="flex items-center gap-2">
                    <label className="flex items-center gap-1">
                      <input type="checkbox" checked={Boolean(m.assignment_optout)} onChange={() => toggleOptOut(m)} /> Opt out of auto-assign
                    </label>
                    <Button size="sm" variant="ghost" onClick={() => removeMember(m)} aria-label="Remove member">
                      <Trash2 className="h-3.5 w-3.5 text-rose-600" />
                    </Button>
                  </div>
                </div>
              ))}
              {members.length === 0 && <p className="text-xs text-slate-500">No members yet. Add a salesperson above to enable quota-based assignment.</p>}
            </div>
          </CardContent>
        </Card>
      )}

      <Card>
        <CardHeader><CardTitle className="text-base">Rule-Based Auto-Assignment</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <div className="flex flex-wrap items-center gap-2">
            <Input placeholder="Rule name" value={ruleName} onChange={(e) => setRuleName(e.target.value)} className="h-9 w-44 text-xs" />
            <select value={ruleMode} onChange={(e) => setRuleMode(e.target.value)} className="h-9 rounded-md border border-slate-200 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-900">
              <option value="least_loaded">Least loaded</option>
              <option value="round_robin">Round robin</option>
              <option value="manual">Manual</option>
            </select>
            <Button size="sm" onClick={createRule} disabled={!ruleName.trim()}><Plus className="mr-1 h-3.5 w-3.5" /> Add Rule</Button>
          </div>
          <div className="space-y-2">
            {rules.map((r) => (
              <div key={r.id} className="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700">
                <span className="font-medium">{r.name} <span className="ml-1 text-slate-500">({r.assignment_mode}{r.team?.name ? ` · ${r.team.name}` : ''})</span></span>
                <Button size="sm" variant="ghost" onClick={() => removeRule(r.id)} aria-label="Delete rule">
                  <Trash2 className="h-3.5 w-3.5 text-rose-600" />
                </Button>
              </div>
            ))}
            {rules.length === 0 && <p className="text-xs text-slate-500">No assignment rules configured.</p>}
          </div>
        </CardContent>
      </Card>
    </div>
  );
}

/** JSDoc: Activity scheduling, completion, overdue filtering, and calendar-by-date view. */
export function CrmActivitiesView({ leads }: { leads: { id: number; name: string }[] }) {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [overdueOnly, setOverdueOnly] = useState(false);
  const [summary, setSummary] = useState('');
  const [activityType, setActivityType] = useState('call');
  const [leadId, setLeadId] = useState('');
  const [dueAt, setDueAt] = useState('');
  const [view, setView] = useState<'list' | 'calendar'>('list');
  const [selectedDay, setSelectedDay] = useState('');

  const activitiesQuery = useQuery({
    queryKey: ['erp', 'crm', 'activities', overdueOnly],
    queryFn: async ({ signal }) => (await api.get('/api/crm/activities', { overdue: overdueOnly ? 1 : undefined }, { signal }))?.data?.data ?? [],
  });

  const createActivity = async () => {
    if (!summary.trim()) return;
    try {
      await api.post('/api/crm/activities', {
        summary: summary.trim(),
        activity_type: activityType,
        lead_id: leadId ? Number(leadId) : null,
        due_at: dueAt || undefined,
      });
      setSummary('');
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
      toast({ title: 'Activity scheduled' });
    } catch (err) {
      toast({ title: 'Failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const complete = async (id: number) => {
    try {
      await api.post(`/api/crm/activities/${id}/complete`, { outcome: 'Completed' });
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
      toast({ title: 'Activity completed' });
    } catch (err) {
      toast({ title: 'Failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const allItems = (activitiesQuery.data ?? []) as Record<string, any>[];
  const dayKey = (a: Record<string, any>) => String(a.due_at || a.scheduled_start || '').slice(0, 10) || 'Unscheduled';
  const calendarDays = Array.from(new Set(allItems.map(dayKey))).sort();
  const items = view === 'calendar' && selectedDay ? allItems.filter((a) => dayKey(a) === selectedDay) : allItems;

  return (
    <Card>
      <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <CardTitle className="text-base">Activities & Follow-ups</CardTitle>
          <Button size="sm" variant={view === 'calendar' ? 'primary' : 'outline'} onClick={() => setView(view === 'list' ? 'calendar' : 'list')}>
            <CalendarClock className="mr-1 h-3.5 w-3.5" /> {view === 'calendar' ? 'List View' : 'Calendar'}
          </Button>
          <Button size="sm" variant={overdueOnly ? 'primary' : 'outline'} onClick={() => setOverdueOnly((v) => !v)}>
            Overdue Only
          </Button>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <select value={activityType} onChange={(e) => setActivityType(e.target.value)} className="h-9 rounded-md border border-slate-200 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="call">Call</option>
            <option value="email">Email</option>
            <option value="meeting">Meeting</option>
            <option value="todo">To-Do</option>
            <option value="followup">Follow-Up</option>
          </select>
          <Input placeholder="Summary..." value={summary} onChange={(e) => setSummary(e.target.value)} className="h-9 w-44" />
          <select value={leadId} onChange={(e) => setLeadId(e.target.value)} className="h-9 rounded-md border border-slate-200 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">Link Lead/Opp</option>
            {leads.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
          </select>
          <Input type="datetime-local" value={dueAt} onChange={(e) => setDueAt(e.target.value)} className="h-9 w-44" />
          <Button size="sm" onClick={createActivity}><Plus className="mr-1 h-4 w-4" /> Schedule</Button>
        </div>
      </CardHeader>
      <CardContent className="space-y-2">
        {view === 'calendar' && (
          <div className="flex flex-wrap gap-2 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
            {calendarDays.map((day) => {
              const count = allItems.filter((a) => dayKey(a) === day).length;
              return (
                <button
                  key={day}
                  type="button"
                  onClick={() => setSelectedDay(selectedDay === day ? '' : day)}
                  className={cn(
                    'rounded-md border px-3 py-1.5 text-xs',
                    selectedDay === day
                      ? 'border-[#FE4E00] bg-[#FE4E00] text-white'
                      : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200'
                  )}
                >
                  {day} <span className="ml-1 font-semibold">({count})</span>
                </button>
              );
            })}
            {selectedDay && (
              <Button size="sm" variant="ghost" onClick={() => setSelectedDay('')}>Show all dates</Button>
            )}
            {calendarDays.length === 0 && <span className="text-xs text-slate-500">No scheduled dates.</span>}
          </div>
        )}
        {items.map((a) => (
          <div key={a.id} className="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
            <div>
              <div className="flex items-center gap-2">
                <Badge variant="outline">{a.activity_type}</Badge>
                <span className="font-medium text-slate-900 dark:text-white">{a.summary}</span>
                <Badge variant="outline">{a.status}</Badge>
              </div>
              <p className="mt-0.5 text-xs text-slate-500">
                {a.lead?.name ? `Lead: ${a.lead.name} · ` : ''}Due: {a.due_at ? String(a.due_at).slice(0, 16) : 'Unscheduled'}
              </p>
            </div>
            {a.status !== 'completed' && (
              <Button size="sm" variant="outline" onClick={() => complete(a.id)}>
                <Check className="mr-1 h-3.5 w-3.5 text-emerald-600" /> Complete
              </Button>
            )}
          </div>
        ))}
        {items.length === 0 && <p className="py-8 text-center text-sm text-slate-500">No activities found.</p>}
      </CardContent>
    </Card>
  );
}

/** JSDoc: Internal notes timeline and secure attachment upload/download for CRM records. */
export function CrmCommunicationView({ leads }: { leads: { id: number; name: string }[] }) {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [body, setBody] = useState('');
  const [leadId, setLeadId] = useState('');
  const [selectedFile, setSelectedFile] = useState<File | null>(null);
  const [attachmentLeadId, setAttachmentLeadId] = useState('');

  const notesQuery = useQuery({
    queryKey: ['erp', 'crm', 'notes'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/notes', {}, { signal }))?.data?.data ?? [],
  });

  const attachmentsQuery = useQuery({
    queryKey: ['erp', 'crm', 'attachments'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/attachments', {}, { signal }))?.data?.data ?? [],
  });

  const uploadAttachment = async () => {
    if (!selectedFile) return;
    try {
      const form = new FormData();
      form.append('file', selectedFile);
      if (attachmentLeadId) form.append('lead_id', attachmentLeadId);
      await api.post('/api/crm/attachments', form);
      setSelectedFile(null);
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm', 'attachments'] });
      toast({ title: 'Attachment uploaded' });
    } catch (err) {
      toast({ title: 'Upload failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const downloadAttachment = async (id: number, name: string) => {
    try {
      const blob = await api.download(`/api/crm/attachments/${id}/download`);
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = name;
      link.click();
      URL.revokeObjectURL(url);
    } catch (err) {
      toast({ title: 'Download failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const addNote = async () => {
    if (!body.trim()) return;
    try {
      await api.post('/api/crm/notes', {
        body: body.trim(),
        lead_id: leadId ? Number(leadId) : null,
        type: 'internal_note',
      });
      setBody('');
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm', 'notes'] });
      toast({ title: 'Internal note added' });
    } catch (err) {
      toast({ title: 'Failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const notes = (notesQuery.data ?? []) as Record<string, any>[];
  const attachments = (attachmentsQuery.data ?? []) as Record<string, any>[];

  return (
    <div className="space-y-4">
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Internal Communication & Notes</CardTitle>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="flex flex-wrap gap-2">
          <select value={leadId} onChange={(e) => setLeadId(e.target.value)} className="h-9 rounded-md border border-slate-200 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">General Note</option>
            {leads.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
          </select>
          <Input placeholder="Write an internal note..." value={body} onChange={(e) => setBody(e.target.value)} className="flex-1" />
          <Button size="sm" onClick={addNote}>Post Note</Button>
        </div>
        <div className="space-y-2">
          {notes.map((n) => (
            <div key={n.id} className="rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700">
              <div className="flex items-center justify-between text-xs text-slate-500">
                <span>{n.author?.name || 'System'} {n.lead?.name ? `· ${n.lead.name}` : ''}</span>
                <span>{String(n.created_at || '').slice(0, 16)}</span>
              </div>
              <p className="mt-1 text-slate-800 dark:text-slate-100">{n.body}</p>
            </div>
          ))}
          {notes.length === 0 && <p className="py-6 text-center text-sm text-slate-500">No internal notes recorded.</p>}
        </div>
      </CardContent>
    </Card>
    <Card>
      <CardHeader><CardTitle className="text-base">Attachments</CardTitle></CardHeader>
      <CardContent className="space-y-3">
        <div className="flex flex-wrap items-center gap-2">
          <select value={attachmentLeadId} onChange={(e) => setAttachmentLeadId(e.target.value)} className="h-9 rounded-md border border-slate-200 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-900">
            <option value="">General Attachment</option>
            {leads.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
          </select>
          <input
            type="file"
            aria-label="Select attachment"
            onChange={(e) => setSelectedFile(e.target.files?.[0] ?? null)}
            className="h-9 text-xs file:mr-2 file:rounded-md file:border-0 file:bg-slate-100 file:px-2 file:py-1 file:text-xs"
          />
          <Button size="sm" onClick={uploadAttachment} disabled={!selectedFile}>
            <Paperclip className="mr-1 h-3.5 w-3.5" /> Upload
          </Button>
          <span className="text-xs text-slate-500">PDF, images, Word/Excel, text/CSV · max 5 MB</span>
        </div>
        <div className="space-y-2">
          {attachments.map((a) => (
            <div key={a.id} className="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700">
              <span className="font-medium text-slate-800 dark:text-slate-100">
                {a.original_name} <span className="ml-1 text-slate-500">({Math.round(Number(a.size_bytes || 0) / 1024)} KB)</span>
              </span>
              <Button size="sm" variant="outline" onClick={() => downloadAttachment(a.id, a.original_name)}>
                <Download className="mr-1 h-3.5 w-3.5" /> Download
              </Button>
            </div>
          ))}
          {attachments.length === 0 && <p className="py-4 text-center text-sm text-slate-500">No attachments yet.</p>}
        </div>
      </CardContent>
    </Card>
    </div>
  );
}
