import { Card, CardContent, CardHeader, CardTitle } from '../ui/card';
import { Badge } from '../ui/badge';

export interface ActivityFeedItem {
  id: string | number;
  module: string;
  title: string;
  subtitle?: string;
  timestamp: string;
}

export default function ActivityFeed({ items }: { items: ActivityFeedItem[] }) {
  return (
    <Card className="h-full">
      <CardHeader className="pb-3">
        <CardTitle className="text-sm font-semibold text-slate-900 dark:text-white">
          Recent Activity
        </CardTitle>
      </CardHeader>
      <CardContent className="space-y-2.5">
        {items.map((item) => (
          <div
            key={item.id}
            className="flex items-start justify-between gap-3 rounded-lg border border-slate-200/80 px-3 py-2.5 text-xs dark:border-slate-800"
          >
            <div className="min-w-0">
              <div className="flex items-center gap-2">
                <Badge variant="outline" className="text-[10px]">{item.module}</Badge>
                <span className="truncate font-semibold text-slate-900 dark:text-white">{item.title}</span>
              </div>
              {item.subtitle && (
                <p className="mt-0.5 truncate text-slate-500 dark:text-slate-400">{item.subtitle}</p>
              )}
            </div>
            <span className="shrink-0 font-mono text-[11px] text-slate-400">{item.timestamp}</span>
          </div>
        ))}
        {items.length === 0 && (
          <p className="py-8 text-center text-xs text-slate-500 dark:text-slate-400">
            No recent activity recorded across your authorized modules.
          </p>
        )}
      </CardContent>
    </Card>
  );
}
