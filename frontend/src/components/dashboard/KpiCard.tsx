import { useNavigate } from 'react-router-dom';
import { ArrowUpRight, type LucideIcon } from 'lucide-react';
import { Card, CardContent } from '../ui/card';
import { cn } from '../../lib/utils';

interface KpiCardProps {
  title: string;
  value: string | number;
  subtitle?: string;
  href?: string;
  icon: LucideIcon;
  tone?: 'neutral' | 'accent' | 'success' | 'warning';
}

const TONE_MAP = {
  neutral: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
  accent: 'bg-orange-50 text-[#FE4E00] dark:bg-orange-950/60 dark:text-[#FF7438]',
  success: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/60 dark:text-emerald-400',
  warning: 'bg-amber-50 text-amber-600 dark:bg-amber-950/60 dark:text-amber-400',
};

export default function KpiCard({
  title,
  value,
  subtitle,
  href,
  icon: Icon,
  tone = 'neutral',
}: KpiCardProps) {
  const navigate = useNavigate();

  return (
    <Card
      onClick={href ? () => navigate(href) : undefined}
      className={cn(
        'transition-all',
        href && 'cursor-pointer hover:border-[#FE4E00]/50 hover:shadow-xs'
      )}
    >
      <CardContent className="p-4 sm:p-5">
        <div className="flex items-start justify-between gap-3">
          <div className={cn('flex h-9 w-9 items-center justify-center rounded-lg shrink-0', TONE_MAP[tone])}>
            <Icon className="h-4 w-4" />
          </div>
          {href && <ArrowUpRight className="h-4 w-4 text-slate-400" />}
        </div>
        <p className="mt-3 text-xs font-medium text-slate-500 dark:text-slate-400">{title}</p>
        <p className="mt-1 text-2xl font-bold tracking-tight tabular-nums text-slate-900 dark:text-white">
          {value}
        </p>
        {subtitle && (
          <p className="mt-1 text-xs text-slate-500 dark:text-slate-400 truncate">{subtitle}</p>
        )}
      </CardContent>
    </Card>
  );
}
