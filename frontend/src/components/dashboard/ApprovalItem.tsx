import { useNavigate } from 'react-router-dom';
import { Badge } from '../ui/badge';
import { Button } from '../ui/button';

interface ApprovalItemProps {
  module: string;
  title: string;
  subtitle: string;
  dateLabel?: string;
  targetRoute: string;
}

export default function ApprovalItem({
  module,
  title,
  subtitle,
  dateLabel,
  targetRoute,
}: ApprovalItemProps) {
  const navigate = useNavigate();

  return (
    <div className="flex items-center justify-between gap-3 rounded-lg border border-slate-200 px-3 py-2.5 dark:border-slate-800">
      <div className="min-w-0">
        <div className="flex items-center gap-2">
          <Badge variant="outline" className="text-[10px]">{module}</Badge>
          <span className="truncate text-sm font-semibold text-slate-900 dark:text-white">{title}</span>
        </div>
        <p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">
          {subtitle}{dateLabel ? ` · ${dateLabel}` : ''}
        </p>
      </div>
      <Button size="sm" variant="outline" onClick={() => navigate(targetRoute)}>
        Review
      </Button>
    </div>
  );
}
