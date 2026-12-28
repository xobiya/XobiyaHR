import type { ReactNode } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '../ui/card';
import ErrorState from '../states/ErrorState';
import EmptyState from '../states/EmptyState';

interface ChartContainerProps {
  title: string;
  subtitle?: string;
  isLoading?: boolean;
  isError?: boolean;
  errorMessage?: string;
  isEmpty?: boolean;
  emptyMessage?: string;
  onRetry?: () => void;
  children: ReactNode;
}

export default function ChartContainer({
  title,
  subtitle,
  isLoading,
  isError,
  errorMessage,
  isEmpty,
  emptyMessage = 'No data available for the selected period.',
  onRetry,
  children,
}: ChartContainerProps) {
  return (
    <Card className="h-full">
      <CardHeader className="pb-2">
        <CardTitle className="text-sm font-semibold text-slate-900 dark:text-white">{title}</CardTitle>
        {subtitle && <p className="text-xs text-slate-500 dark:text-slate-400">{subtitle}</p>}
      </CardHeader>
      <CardContent>
        {isLoading ? (
          <div className="h-64 animate-pulse rounded-lg bg-slate-100 dark:bg-slate-800" />
        ) : isError ? (
          <ErrorState message={errorMessage || 'Failed to load chart data.'} onRetry={onRetry} />
        ) : isEmpty ? (
          <EmptyState title="No records yet" description={emptyMessage} />
        ) : (
          <div className="h-64">{children}</div>
        )}
      </CardContent>
    </Card>
  );
}
