import { cn } from '../../lib/utils';

export type ReportingPeriod = 'today' | 'week' | 'month' | '30d' | 'quarter' | 'ytd';

export const PERIOD_OPTIONS: { id: ReportingPeriod; label: string }[] = [
  { id: 'today', label: 'Today' },
  { id: 'week', label: 'This Week' },
  { id: 'month', label: 'This Month' },
  { id: '30d', label: 'Last 30 Days' },
  { id: 'quarter', label: 'This Quarter' },
  { id: 'ytd', label: 'This Year' },
];

export function periodToDateRange(period: ReportingPeriod): { date_from: string; date_to: string } {
  const now = new Date();
  const to = now.toISOString().slice(0, 10);
  const fromDate = new Date(now);

  if (period === 'today') {
    return { date_from: to, date_to: to };
  }
  if (period === 'week') {
    const day = now.getDay();
    fromDate.setDate(now.getDate() - (day === 0 ? 6 : day - 1));
  } else if (period === 'month') {
    fromDate.setDate(1);
  } else if (period === '30d') {
    fromDate.setDate(now.getDate() - 30);
  } else if (period === 'quarter') {
    const quarterMonth = Math.floor(now.getMonth() / 3) * 3;
    fromDate.setMonth(quarterMonth, 1);
  } else {
    fromDate.setMonth(0, 1);
  }

  return { date_from: fromDate.toISOString().slice(0, 10), date_to: to };
}

interface DateRangeSelectorProps {
  value: ReportingPeriod;
  onChange: (period: ReportingPeriod) => void;
}

export default function DateRangeSelector({ value, onChange }: DateRangeSelectorProps) {
  return (
    <div className="inline-flex flex-wrap items-center gap-1 rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900">
      {PERIOD_OPTIONS.map((opt) => (
        <button
          key={opt.id}
          type="button"
          onClick={() => onChange(opt.id)}
          className={cn(
            'rounded-md px-2.5 py-1 text-xs font-medium transition-colors cursor-pointer',
            value === opt.id
              ? 'bg-[#0F172A] text-white dark:bg-[#FE4E00]'
              : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'
          )}
        >
          {opt.label}
        </button>
      ))}
    </div>
  );
}
