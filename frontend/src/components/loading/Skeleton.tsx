import type { HTMLAttributes } from 'react';

type SkeletonProps = HTMLAttributes<HTMLDivElement>;

/** A shimmer-aware base placeholder that respects reduced-motion preferences. */
export function Skeleton({ className = '', ...props }: SkeletonProps) {
  return (
    <div
      aria-hidden="true"
      className={`animate-pulse motion-reduce:animate-none rounded bg-slate-200 dark:bg-slate-700 ${className}`}
      {...props}
    />
  );
}

export function TextSkeleton({ className = '' }: { className?: string }) {
  return <Skeleton className={`h-4 ${className}`} />;
}

export function AvatarSkeleton({ className = '' }: { className?: string }) {
  return <Skeleton className={`h-10 w-10 rounded-full ${className}`} />;
}

export function ButtonSkeleton({ className = '' }: { className?: string }) {
  return <Skeleton className={`h-10 w-28 rounded-md ${className}`} />;
}

export function CardSkeleton({ className = '' }: { className?: string }) {
  return (
    <div className={`card-swiss space-y-4 ${className}`}>
      <Skeleton className="h-4 w-1/3" />
      <Skeleton className="h-8 w-1/2" />
      <Skeleton className="h-3 w-4/5" />
    </div>
  );
}

export function KPICardSkeleton() {
  return (
    <div className="card-swiss space-y-3">
      <Skeleton className="h-3 w-2/5" />
      <Skeleton className="h-8 w-1/2" />
    </div>
  );
}

export function TableRowSkeleton({ columns = 5 }: { columns?: number }) {
  return (
    <tr>
      {Array.from({ length: columns }).map((_, index) => (
        <td key={index} className="px-4 py-3">
          <Skeleton className="h-4 w-full max-w-32" />
        </td>
      ))}
    </tr>
  );
}

export function TableSkeleton({ rows = 6, columns = 5, showToolbar = true }: { rows?: number; columns?: number; showToolbar?: boolean }) {
  return (
    <div className="card-swiss overflow-hidden" role="status" aria-label="Loading table">
      {showToolbar && (
        <div className="flex items-center gap-3 border-b border-slate-100 p-4">
          <Skeleton className="h-10 flex-1 max-w-sm" />
          <Skeleton className="h-10 w-24" />
          <Skeleton className="h-10 w-24" />
        </div>
      )}
      <table className="w-full">
        <thead>
          <tr>
            {Array.from({ length: columns }).map((_, index) => (
              <th key={index} className="px-4 py-3">
                <Skeleton className="h-3 w-20" />
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {Array.from({ length: rows }).map((_, index) => (
            <TableRowSkeleton key={index} columns={columns} />
          ))}
        </tbody>
      </table>
      <div className="flex justify-end gap-2 border-t border-slate-100 p-4">
        <Skeleton className="h-8 w-8" />
        <Skeleton className="h-8 w-8" />
      </div>
    </div>
  );
}

export function ChartSkeleton({ className = 'h-64' }: { className?: string }) {
  return (
    <div className={`card-swiss flex items-end gap-3 ${className}`} role="status" aria-label="Loading chart">
      {[55, 82, 68, 92, 48, 76, 62].map((height, index) => (
        <Skeleton key={index} className="flex-1" style={{ height: `${height}%` }} />
      ))}
    </div>
  );
}

export function FormSkeleton({ fields = 5 }: { fields?: number }) {
  return (
    <div className="card-swiss space-y-5" role="status" aria-label="Loading form">
      <Skeleton className="h-7 w-1/3" />
      {Array.from({ length: fields }).map((_, index) => (
        <div key={index} className="space-y-2">
          <Skeleton className="h-3 w-24" />
          <Skeleton className="h-10 w-full" />
        </div>
      ))}
      <div className="flex justify-end gap-3">
        <ButtonSkeleton className="w-20" />
        <ButtonSkeleton className="w-24" />
      </div>
    </div>
  );
}

export function ListSkeleton({ rows = 5 }: { rows?: number }) {
  return (
    <div className="space-y-3" role="status" aria-label="Loading list">
      {Array.from({ length: rows }).map((_, index) => (
        <div key={index} className="flex items-center gap-3">
          <AvatarSkeleton />
          <div className="flex-1 space-y-2">
            <TextSkeleton className="w-2/5" />
            <TextSkeleton className="w-4/5" />
          </div>
        </div>
      ))}
    </div>
  );
}

export function KanbanSkeleton({ columns = 4 }: { columns?: number }) {
  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" role="status" aria-label="Loading Kanban board">
      {Array.from({ length: columns }).map((_, index) => (
        <div key={index} className="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
          <Skeleton className="mb-4 h-5 w-1/2" />
          {Array.from({ length: 3 }).map((__, rowIndex) => (
            <Skeleton key={rowIndex} className="mb-3 h-24 w-full" />
          ))}
        </div>
      ))}
    </div>
  );
}

export function DashboardSkeleton() {
  return (
    <div className="space-y-6" role="status" aria-label="Loading dashboard">
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {Array.from({ length: 4 }).map((_, index) => <KPICardSkeleton key={index} />)}
      </div>
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <ChartSkeleton />
        <CardSkeleton />
      </div>
      <TableSkeleton rows={5} columns={4} showToolbar={false} />
    </div>
  );
}

export function PageHeaderSkeleton() {
  return (
    <div className="flex items-start justify-between gap-4">
      <div className="space-y-3">
        <Skeleton className="h-8 w-48" />
        <Skeleton className="h-4 w-72 max-w-full" />
      </div>
      <div className="flex gap-2">
        <ButtonSkeleton className="w-20" />
        <ButtonSkeleton />
      </div>
    </div>
  );
}

export function ModulePageSkeleton() {
  return (
    <div className="space-y-6" role="status" aria-label="Loading module">
      <PageHeaderSkeleton />
      <TableSkeleton />
    </div>
  );
}

export function SidebarSkeleton() {
  return (
    <div className="space-y-3 p-3" role="status" aria-label="Loading navigation">
      {Array.from({ length: 8 }).map((_, index) => (
        <div key={index} className="flex items-center gap-3 px-2">
          <Skeleton className="h-8 w-8 rounded-md" />
          <Skeleton className="h-4 flex-1" />
        </div>
      ))}
    </div>
  );
}
