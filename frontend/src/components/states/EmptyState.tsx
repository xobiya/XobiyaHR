import { Inbox, Plus } from 'lucide-react';

export default function EmptyState({ title = 'No records found', description = 'Create a record or adjust your filters.', actionLabel, onAction }: { title?: string; description?: string; actionLabel?: string; onAction?: () => void }) {
  return (
    <div className="rounded-xl border border-dashed border-slate-300 p-8 text-center dark:border-slate-700">
      <Inbox className="mx-auto h-8 w-8 text-slate-400" />
      <h2 className="mt-3 font-semibold text-slate-900 dark:text-slate-100">{title}</h2>
      <p className="mt-1 text-sm text-slate-500">{description}</p>
      {actionLabel && onAction && (
        <button type="button" onClick={onAction} className="btn-primary mx-auto mt-4 flex items-center gap-2">
          <Plus className="h-4 w-4" />
          {actionLabel}
        </button>
      )}
    </div>
  );
}
