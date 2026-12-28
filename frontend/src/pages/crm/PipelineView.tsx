import { useState, type DragEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useApi } from '@/lib/api';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { useToast } from '@/components/ui/use-toast';
import { KanbanSkeleton } from '@/components/loading/Skeleton';
import ErrorState from '@/components/states/ErrorState';
import type { CrmLeadRecord, CrmStageRecord } from './types';

interface PipelineColumn {
  stage: CrmStageRecord;
  count: number;
  expected_revenue: number;
  weighted_revenue: number;
  opportunities: CrmLeadRecord[];
}

/** JSDoc: Drag-and-drop Kanban pipeline backed by /api/crm/pipeline and stage transitions. */
export default function PipelineView() {
  const { api } = useApi();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [draggingId, setDraggingId] = useState<number | null>(null);
  const [dragOverStageId, setDragOverStageId] = useState<number | null>(null);

  const pipelineQuery = useQuery({
    queryKey: ['erp', 'crm', 'pipeline'],
    queryFn: async ({ signal }) => {
      const res = await api.get('/api/crm/pipeline', {}, { signal });
      return res?.data as {
        columns: PipelineColumn[];
        totals: { count: number; expected_revenue: number; weighted_revenue: number };
      };
    },
  });

  const handleDragStart = (e: DragEvent<HTMLDivElement>, oppId: number) => {
    setDraggingId(oppId);
    e.dataTransfer.setData('text/plain', String(oppId));
    e.dataTransfer.effectAllowed = 'move';
  };

  const handleDrop = async (e: DragEvent<HTMLDivElement>, targetStageId: number) => {
    e.preventDefault();
    setDragOverStageId(null);
    const idStr = e.dataTransfer.getData('text/plain');
    const oppId = Number(idStr || draggingId);
    setDraggingId(null);
    if (!oppId) return;

    try {
      await api.post(`/api/crm/opportunities/${oppId}/stage`, { stage_id: targetStageId });
      await queryClient.invalidateQueries({ queryKey: ['erp', 'crm'] });
      toast({ title: 'Stage updated', description: 'Opportunity moved and weighted revenue recalculated.' });
    } catch (err) {
      toast({
        title: 'Stage transition blocked',
        description: err instanceof Error ? err.message : 'Unable to move opportunity.',
        variant: 'destructive',
      });
    }
  };

  if (pipelineQuery.isPending) return <KanbanSkeleton />;
  if (pipelineQuery.isError) {
    return (
      <ErrorState
        message={pipelineQuery.error instanceof Error ? pipelineQuery.error.message : 'Failed to load pipeline'}
        onRetry={() => pipelineQuery.refetch()}
      />
    );
  }

  const columns = pipelineQuery.data?.columns ?? [];
  const totals = pipelineQuery.data?.totals;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 dark:border-slate-700 dark:bg-slate-800/50">
        <div>
          <h3 className="text-sm font-semibold text-slate-900 dark:text-white">Opportunity Pipeline</h3>
          <p className="text-xs text-slate-500">Drag opportunities across stages to update probability and weighted revenue.</p>
        </div>
        {totals && (
          <div className="flex items-center gap-4 text-xs tabular-nums">
            <span><strong>{totals.count}</strong> deals</span>
            <span>Expected: <strong>${totals.expected_revenue.toLocaleString()}</strong></span>
            <span className="text-[#FE4E00] dark:text-[#FF7438]">
              Weighted: <strong>${totals.weighted_revenue.toLocaleString()}</strong>
            </span>
          </div>
        )}
      </div>

      <div className="flex gap-4 overflow-x-auto pb-4">
        {columns.map((col) => {
          const isOver = dragOverStageId === col.stage.id;
          return (
            <div
              key={col.stage.id}
              onDragOver={(e) => {
                e.preventDefault();
                setDragOverStageId(col.stage.id);
              }}
              onDragLeave={() => setDragOverStageId((prev) => (prev === col.stage.id ? null : prev))}
              onDrop={(e) => handleDrop(e, col.stage.id)}
              className={`min-w-[280px] flex-1 rounded-xl border transition-colors ${
                isOver
                  ? 'border-[#FE4E00] bg-orange-50/40 dark:bg-orange-950/20'
                  : 'border-slate-200 bg-slate-50/70 dark:border-slate-700 dark:bg-slate-800/40'
              }`}
            >
              <div className="border-b border-slate-200 p-3 dark:border-slate-700">
                <div className="flex items-center justify-between gap-2">
                  <span className="text-sm font-semibold text-slate-900 dark:text-white">{col.stage.name}</span>
                  <Badge variant="outline" className="text-[11px] tabular-nums">
                    {col.count} · {Number(col.stage.probability)}%
                  </Badge>
                </div>
                <div className="mt-1 flex items-center justify-between text-xs text-slate-500 tabular-nums">
                  <span>Exp: ${col.expected_revenue.toLocaleString()}</span>
                  <span>Wtd: ${col.weighted_revenue.toLocaleString()}</span>
                </div>
              </div>

              <div className="space-y-2.5 p-3">
                {col.opportunities.map((opp) => (
                  <Card
                    key={opp.id}
                    draggable
                    onDragStart={(e) => handleDragStart(e, opp.id)}
                    className="cursor-grab active:cursor-grabbing hover:border-slate-300 dark:hover:border-slate-600"
                  >
                    <CardHeader className="p-3 pb-1">
                      <div className="flex items-start justify-between gap-2">
                        <CardTitle className="text-sm font-semibold leading-snug">{opp.name}</CardTitle>
                        {opp.reference && (
                          <span className="shrink-0 font-mono text-[10px] text-slate-400">{opp.reference}</span>
                        )}
                      </div>
                    </CardHeader>
                    <CardContent className="space-y-1.5 p-3 pt-1 text-xs text-slate-600 dark:text-slate-300">
                      {opp.partner_name && <p className="truncate font-medium">{opp.partner_name}</p>}
                      <div className="flex items-center justify-between tabular-nums">
                        <span className="font-semibold text-slate-900 dark:text-white">
                          ${Number(opp.expected_revenue || 0).toLocaleString()}
                        </span>
                        <span className="text-slate-500">
                          Wtd ${Number(opp.weighted_revenue || 0).toLocaleString()} ({Number(opp.probability || 0)}%)
                        </span>
                      </div>
                      <div className="flex items-center justify-between text-[11px] text-slate-400">
                        <span>{opp.user?.name || 'Unassigned'}</span>
                        <span>{opp.team?.name || ''}</span>
                      </div>
                    </CardContent>
                  </Card>
                ))}
                {col.opportunities.length === 0 && (
                  <div className="rounded-lg border border-dashed border-slate-200 py-8 text-center text-xs text-slate-400 dark:border-slate-700">
                    Drop opportunity here
                  </div>
                )}
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}
