import { Line, LineChart, ResponsiveContainer } from 'recharts';
import { TrendingDown, TrendingUp } from 'lucide-react';
import { cn } from '../../../lib/utils';
import type { ErpKpiMetric } from './mockData';

const STROKE_COLORS: Record<ErpKpiMetric['tone'], string> = {
  indigo: '#4F46E5',
  emerald: '#10B981',
  amber: '#F59E0B',
  rose: '#EF4444',
};

export default function KpiSparklineCards({ metrics }: { metrics: ErpKpiMetric[] }) {
  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      {metrics.map((metric) => {
        const stroke = STROKE_COLORS[metric.tone];
        return (
          <div
            key={metric.id}
            className="rounded-xl border border-slate-200/80 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] transition-shadow hover:shadow-md dark:border-slate-800 dark:bg-slate-900"
          >
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="text-xs font-medium text-slate-500 dark:text-slate-400">
                  {metric.label}
                </p>
                <p className="mt-2 text-2xl font-bold tracking-tight tabular-nums text-slate-900 dark:text-white">
                  {metric.value}
                </p>
                <div className="mt-2 inline-flex items-center gap-1 text-xs font-semibold">
                  {metric.positive ? (
                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                      <TrendingUp className="h-3 w-3" /> {metric.change}
                    </span>
                  ) : (
                    <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300">
                      <TrendingDown className="h-3 w-3" /> {metric.change}
                    </span>
                  )}
                  <span className="text-[11px] font-normal text-slate-400">vs last month</span>
                </div>
              </div>

              <div className="h-14 w-24 shrink-0">
                <ResponsiveContainer width="100%" height="100%">
                  <LineChart data={metric.sparkline}>
                    <Line
                      type="monotone"
                      dataKey="v"
                      stroke={stroke}
                      strokeWidth={2.2}
                      dot={false}
                      isAnimationActive={false}
                    />
                  </LineChart>
                </ResponsiveContainer>
              </div>
            </div>
          </div>
        );
      })}
    </div>
  );
}
