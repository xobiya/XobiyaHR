import { WifiOff } from 'lucide-react';

export default function OfflineState({ hasCachedContent = false, onRetry }: { hasCachedContent?: boolean; onRetry?: () => void }) {
  return (
    <div className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200" role="status">
      <div className="flex items-center gap-3">
        <WifiOff className="h-5 w-5" />
        <div className="flex-1">
          <strong>Connection unavailable.</strong>
          {hasCachedContent ? ' Previously loaded data is still visible and may be outdated.' : ' This view could not be loaded.'}
        </div>
        {onRetry && (
          <button type="button" onClick={onRetry} className="btn-secondary shrink-0">
            Retry
          </button>
        )}
      </div>
    </div>
  );
}
