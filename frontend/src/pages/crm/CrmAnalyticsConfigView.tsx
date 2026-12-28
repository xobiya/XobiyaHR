import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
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
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useToast } from '@/components/ui/use-toast';
import { Plus, Redo2 } from 'lucide-react';
import type { CrmLeadRecord } from './types';

export function CrmLostView({ leads }: { leads: CrmLeadRecord[] }) {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();

  const lostLeads = leads.filter((l) => l.status === 'lost' || l.won_status === 'lost' || !l.active);

  const reopen = async (id: number) => {
    try {
      await api.post(`/api/crm/leads/${id}/restore`, { reason: 'Reopened from Lost Opportunities' });
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
      toast({ title: 'Opportunity reopened' });
    } catch (err) {
      toast({ title: 'Reopen failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Lost Opportunities ({lostLeads.length})</CardTitle>
      </CardHeader>
      <CardContent className="space-y-2">
        {lostLeads.map((l) => (
          <div key={l.id} className="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
            <div>
              <p className="font-medium text-slate-900 dark:text-white">{l.name}</p>
              <p className="text-xs text-slate-500">
                Reason: {l.lost_reason?.name || 'Unspecified'} · Lost Value: ${Number(l.expected_revenue || 0).toLocaleString()}
              </p>
            </div>
            <Button size="sm" variant="outline" onClick={() => reopen(l.id)}>
              <Redo2 className="mr-1 h-3.5 w-3.5" /> Reopen
            </Button>
          </div>
        ))}
        {lostLeads.length === 0 && <p className="py-8 text-center text-sm text-slate-500">No lost opportunities.</p>}
      </CardContent>
    </Card>
  );
}

export function CrmSourcesView({
  sources,
  campaigns,
}: {
  sources: Record<string, any>[];
  campaigns: Record<string, any>[];
}) {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [sourceName, setSourceName] = useState('');
  const [sourceCode, setSourceCode] = useState('');
  const [campName, setCampName] = useState('');
  const [campCode, setCampCode] = useState('');

  const addSource = async () => {
    if (!sourceName.trim() || !sourceCode.trim()) return;
    try {
      await api.post('/api/crm/sources', { name: sourceName.trim(), code: sourceCode.trim() });
      setSourceName('');
      setSourceCode('');
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
      toast({ title: 'Source created' });
    } catch (err) {
      toast({ title: 'Failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const addCampaign = async () => {
    if (!campName.trim() || !campCode.trim()) return;
    try {
      await api.post('/api/crm/campaigns', { name: campName.trim(), code: campCode.trim() });
      setCampName('');
      setCampCode('');
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
      toast({ title: 'Campaign created' });
    } catch (err) {
      toast({ title: 'Failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  return (
    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
      <Card>
        <CardHeader><CardTitle className="text-base">Lead Sources (UTM)</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <div className="flex gap-2">
            <Input placeholder="Source name" value={sourceName} onChange={(e) => setSourceName(e.target.value)} />
            <Input placeholder="Code (e.g. linkedin)" value={sourceCode} onChange={(e) => setSourceCode(e.target.value)} />
            <Button size="sm" onClick={addSource}><Plus className="h-4 w-4" /></Button>
          </div>
          <div className="space-y-1.5">
            {sources.map((s) => (
              <div key={s.id} className="flex items-center justify-between rounded-md border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700">
                <span>{s.name}</span>
                <Badge variant="outline" className="font-mono text-xs">{s.code}</Badge>
              </div>
            ))}
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle className="text-base">Campaigns</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <div className="flex gap-2">
            <Input placeholder="Campaign name" value={campName} onChange={(e) => setCampName(e.target.value)} />
            <Input placeholder="Code" value={campCode} onChange={(e) => setCampCode(e.target.value)} />
            <Button size="sm" onClick={addCampaign}><Plus className="h-4 w-4" /></Button>
          </div>
          <div className="space-y-1.5">
            {campaigns.map((c) => (
              <div key={c.id} className="flex items-center justify-between rounded-md border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700">
                <span>{c.name}</span>
                <Badge variant="outline" className="font-mono text-xs">{c.code}</Badge>
              </div>
            ))}
            {campaigns.length === 0 && <p className="text-xs text-slate-500">No campaigns created yet.</p>}
          </div>
        </CardContent>
      </Card>
    </div>
  );
}

export function CrmReportsView() {
  const { api } = useApi();
  const reportsQuery = useQuery({
    queryKey: ['erp', 'crm', 'reports'],
    queryFn: async ({ signal }) => (await api.get('/api/crm/reports', {}, { signal }))?.data ?? {},
  });

  const data = (reportsQuery.data ?? {}) as Record<string, any[]>;

  return (
    <div className="space-y-6">
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader><CardTitle className="text-base">Salesperson Performance</CardTitle></CardHeader>
          <CardContent className="h-64">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={data.by_salesperson ?? []}>
                <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                <XAxis dataKey="salesperson" tick={{ fontSize: 12 }} />
                <YAxis tick={{ fontSize: 12 }} />
                <Tooltip />
                <Bar dataKey="won_revenue" name="Won Revenue" fill="#0f172a" radius={[4, 4, 0, 0]} />
                <Bar dataKey="open_pipeline" name="Open Pipeline" fill="#fe4e00" radius={[4, 4, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </CardContent>
        </Card>

        <Card>
          <CardHeader><CardTitle className="text-base">Lost Reason Breakdown</CardTitle></CardHeader>
          <CardContent className="space-y-2">
            {(data.lost_analysis ?? []).map((row) => (
              <div key={row.reason} className="flex items-center justify-between rounded-md border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
                <span>{row.reason}</span>
                <span className="font-semibold tabular-nums">
                  {row.lost_count} lost (${Number(row.lost_revenue || 0).toLocaleString()})
                </span>
              </div>
            ))}
            {(data.lost_analysis ?? []).length === 0 && (
              <p className="py-8 text-center text-sm text-slate-500">No lost reason records yet.</p>
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  );
}

export function CrmConfigurationView({
  stages,
  lostReasons,
  activityTypes,
}: {
  stages: Record<string, any>[];
  lostReasons: Record<string, any>[];
  activityTypes: Record<string, any>[];
}) {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [stageName, setStageName] = useState('');
  const [stageProb, setStageProb] = useState('50');
  const [reasonName, setReasonName] = useState('');

  const addStage = async () => {
    if (!stageName.trim()) return;
    try {
      await api.post('/api/crm/stages', { name: stageName.trim(), probability: Number(stageProb) || 0, sequence: (stages.length + 1) * 10 });
      setStageName('');
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
      toast({ title: 'Pipeline stage added' });
    } catch (err) {
      toast({ title: 'Failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  const addReason = async () => {
    if (!reasonName.trim()) return;
    try {
      await api.post('/api/crm/lost-reasons', { name: reasonName.trim() });
      setReasonName('');
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
      toast({ title: 'Lost reason added' });
    } catch (err) {
      toast({ title: 'Failed', description: err instanceof Error ? err.message : undefined, variant: 'destructive' });
    }
  };

  return (
    <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
      <Card>
        <CardHeader><CardTitle className="text-base">Pipeline Stages</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <div className="flex gap-2">
            <Input placeholder="Stage name" value={stageName} onChange={(e) => setStageName(e.target.value)} />
            <Input type="number" placeholder="%" value={stageProb} onChange={(e) => setStageProb(e.target.value)} className="w-20" />
            <Button size="sm" onClick={addStage}><Plus className="h-4 w-4" /></Button>
          </div>
          <div className="space-y-1.5">
            {stages.map((s) => (
              <div key={s.id} className="flex items-center justify-between rounded-md border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700">
                <span>{s.name}</span>
                <Badge variant="outline">{Number(s.probability)}%</Badge>
              </div>
            ))}
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle className="text-base">Lost Reasons</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          <div className="flex gap-2">
            <Input placeholder="New lost reason" value={reasonName} onChange={(e) => setReasonName(e.target.value)} />
            <Button size="sm" onClick={addReason}><Plus className="h-4 w-4" /></Button>
          </div>
          <div className="space-y-1.5">
            {lostReasons.map((r) => (
              <div key={r.id} className="rounded-md border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700">
                {r.name}
              </div>
            ))}
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle className="text-base">Activity Types</CardTitle></CardHeader>
        <CardContent className="space-y-1.5">
          {activityTypes.map((t) => (
            <div key={t.id} className="flex items-center justify-between rounded-md border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700">
              <span>{t.name}</span>
              <Badge variant="outline">{t.category}</Badge>
            </div>
          ))}
        </CardContent>
      </Card>
    </div>
  );
}
