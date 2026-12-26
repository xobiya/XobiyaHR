import { AlertTriangle, RefreshCw } from 'lucide-react';

export default function ErrorState({ message, onRetry, title = 'Unable to load data' }: { message?: string; onRetry?: () => void; title?: string }) {
  return (
    <div className="rounded-xl border border-red-200 bg-red-50 p-6 text-center dark:border-red-900 dark:bg-red-950/30" role="alert">
      <AlertTriangle className="mx-auto h-8 w-8 text-red-500" />
      <h2 className="mt-3 font-semibold text-slate-900 dark:text-slate-100">{title}</h2>
      <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">{message || 'Please try again.'}</p>
      {onRetry && (
        <button type="button" onClick={onRetry} className="btn-secondary mx-auto mt-4 flex items-center gap-2">
          <RefreshCw className="h-4 w-4" />
          Retry
        </button>
      )}
    </div>
  );
}
