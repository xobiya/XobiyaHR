import { useState } from 'react';
import { AlertTriangle, CheckCircle2, Clock, PackageX, X } from 'lucide-react';
import { Badge } from '../../ui/badge';
import { useToast } from '../../ui/use-toast';
import { cn } from '../../../lib/utils';
import {
  ACTIVITY_TIMELINE,
  LOW_STOCK_ALERTS,
  PENDING_APPROVALS,
  type PendingApproval,
} from './mockData';

const DOT_TONES = {
  indigo: 'bg-[#4F46E5]',
  emerald: 'bg-emerald-500',
  amber: 'bg-amber-500',
  rose: 'bg-rose-500',
};

export default function OperationsSidePanels() {
  const { toast } = useToast();
  const [approvals, setApprovals] = useState<PendingApproval[]>(PENDING_APPROVALS);

  const handleDecision = (item: PendingApproval, approved: boolean) => {
    setApprovals((prev) => prev.filter((a) => a.id !== item.id));
    toast({
      title: approved ? `Approved: ${item.title}` : `Rejected: ${item.title}`,
      description: `${item.type} from ${item.requester} updated.`,
    });
  };

  return (
    <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
      {/* Low-Stock Alerts */}
      <div className="rounded-xl border border-slate-200/80 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] dark:border-slate-800 dark:bg-slate-900 lg:col-span-4">
        <div className="mb-3 flex items-center justify-between">
          <h2 className="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
            <AlertTriangle className="h-4 w-4 text-amber-500" />
            Low-Stock Alerts
          </h2>
          <Badge variant="outline" className="border-amber-200 bg-amber-50 text-[11px] text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
            {LOW_STOCK_ALERTS.length} SKUs
          </Badge>
        </div>
        <div className="space-y-2.5">
          {LOW_STOCK_ALERTS.map((item) => (
            <div
              key={item.id}
              className="flex items-center justify-between gap-3 rounded-lg border border-slate-100 bg-slate-50/70 p-3 dark:border-slate-800 dark:bg-slate-800/40"
            >
              <div className="min-w-0">
                <p className="truncate text-xs font-semibold text-slate-900 dark:text-white">
                  {item.product}
                </p>
                <p className="text-[11px] text-slate-500">
                  {item.sku} · {item.warehouse}
                </p>
              </div>
              <div className="text-right shrink-0">
                <span className="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700 dark:bg-rose-950/60 dark:text-rose-300">
                  <PackageX className="h-3 w-3" /> {item.remaining} left
                </span>
                <p className="mt-0.5 text-[10px] text-slate-400">Min {item.reorderLevel}</p>
              </div>
            </div>
          ))}
        </div>
      </div>

      {/* Pending Approvals */}
      <div className="rounded-xl border border-slate-200/80 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] dark:border-slate-800 dark:bg-slate-900 lg:col-span-4">
        <div className="mb-3 flex items-center justify-between">
          <h2 className="text-sm font-bold text-slate-900 dark:text-white">Pending Approvals</h2>
          <Badge variant="outline" className="text-[11px]">{approvals.length}</Badge>
        </div>
        <div className="space-y-2.5">
          {approvals.map((item) => (
            <div
              key={item.id}
              className="flex items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50/70 p-3 dark:border-slate-800 dark:bg-slate-800/40"
            >
              <div className="min-w-0">
                <p className="truncate text-xs font-semibold text-slate-900 dark:text-white">
                  {item.title}
                </p>
                <p className="text-[11px] text-slate-500">
                  {item.requester} · {item.submitted}
                  {item.amount ? ` · ${item.amount}` : ''}
                </p>
              </div>
              <div className="flex shrink-0 items-center gap-1">
                <button
                  type="button"
                  onClick={() => handleDecision(item, true)}
                  aria-label={`Approve ${item.title}`}
                  className="rounded-md bg-emerald-50 p-1.5 text-emerald-600 hover:bg-emerald-100 dark:bg-emerald-950/60 dark:text-emerald-400 cursor-pointer"
                >
                  <CheckCircle2 className="h-4 w-4" />
                </button>
                <button
                  type="button"
                  onClick={() => handleDecision(item, false)}
                  aria-label={`Reject ${item.title}`}
                  className="rounded-md bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100 dark:bg-rose-950/60 dark:text-rose-400 cursor-pointer"
                >
                  <X className="h-4 w-4" />
                </button>
              </div>
            </div>
          ))}
          {approvals.length === 0 && (
            <div className="py-8 text-center text-xs text-slate-500">
              All pending approvals have been reviewed.
            </div>
          )}
        </div>
      </div>

      {/* Recent Activity Timeline */}
      <div className="rounded-xl border border-slate-200/80 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] dark:border-slate-800 dark:bg-slate-900 lg:col-span-4">
        <div className="mb-3 flex items-center justify-between">
          <h2 className="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
            <Clock className="h-4 w-4 text-slate-400" />
            Recent Activity
          </h2>
        </div>
        <ol className="space-y-3 border-l border-slate-200 pl-4 dark:border-slate-800">
          {ACTIVITY_TIMELINE.map((ev) => (
            <li key={ev.id} className="relative text-xs">
              <span
                className={cn(
                  'absolute -left-[21px] top-1 h-2.5 w-2.5 rounded-full ring-4 ring-white dark:ring-slate-900',
                  DOT_TONES[ev.tone]
                )}
              />
              <p className="text-slate-700 dark:text-slate-200">
                <span className="font-semibold text-slate-900 dark:text-white">{ev.actor}</span>{' '}
                {ev.action}{' '}
                <span className="font-mono font-medium text-indigo-600 dark:text-indigo-400">
                  {ev.target}
                </span>
              </p>
              <p className="mt-0.5 text-[11px] text-slate-400">{ev.time}</p>
            </li>
          ))}
        </ol>
      </div>
    </div>
  );
}
