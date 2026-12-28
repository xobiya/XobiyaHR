import { useNavigate } from 'react-router-dom';
import { ShieldAlert, ArrowLeft } from 'lucide-react';
import { Button } from '../ui/button';

interface AccessRestrictedStateProps {
  title?: string;
  description?: string;
}

/**
 * Displayed when a module is not activated for the organization or the
 * authenticated user lacks permission for the requested workspace.
 */
export default function AccessRestrictedState({
  title = 'Access Restricted',
  description = 'You do not have permission to view this module, or it has not been activated for your organization.',
}: AccessRestrictedStateProps) {
  const navigate = useNavigate();

  return (
    <div className="flex min-h-[45vh] flex-col items-center justify-center rounded-xl border border-slate-200 bg-white p-8 text-center dark:border-slate-800 dark:bg-slate-900">
      <div className="mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-orange-50 text-[#FE4E00] dark:bg-orange-950/60 dark:text-[#FF7438]">
        <ShieldAlert size={22} />
      </div>
      <h3 className="text-lg font-bold text-slate-900 dark:text-white">{title}</h3>
      <p className="mt-2 max-w-md text-sm text-slate-500 dark:text-slate-400">{description}</p>
      <Button className="mt-6" variant="outline" onClick={() => navigate('/dashboard')}>
        <ArrowLeft className="mr-2 h-4 w-4" /> Return to Global Dashboard
      </Button>
    </div>
  );
}
