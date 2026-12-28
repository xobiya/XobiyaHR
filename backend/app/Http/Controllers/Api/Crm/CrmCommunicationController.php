<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\ApiController;
use App\Models\CrmActivity;
use App\Models\CrmAssignmentHistory;
use App\Models\CrmAttachment;
use App\Models\CrmFollower;
use App\Models\CrmLead;
use App\Models\CrmNote;
use App\Models\CrmStageHistory;
use App\Models\Hr\HrNotification;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmAttachmentService;
use App\Services\Crm\CrmAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CrmCommunicationController extends ApiController
{
    public function __construct(private readonly CrmAttachmentService $attachmentService)
    {
    }

    public function notes(Request $request)
    {
        $user = $request->user();
        $query = CrmNote::query()
            ->where('company_id', $user->company_id)
            ->with(['author', 'lead', 'partner', 'attachments'])
            ->latest();

        if ($request->filled('lead_id')) {
            $query->where('lead_id', (int) $request->input('lead_id'));
        }
        if ($request->filled('partner_id')) {
            $query->where('partner_id', (int) $request->input('partner_id'));
        }

        return $this->success($query->paginate(30));
    }

    public function storeNote(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'lead_id' => 'nullable|exists:crm_leads,id',
            'partner_id' => 'nullable|exists:res_partners,id',
            'type' => 'nullable|in:internal_note,call,email,meeting,system',
            'subject' => 'nullable|string|max:200',
            'body' => 'required|string|max:5000',
            'is_pinned' => 'boolean',
        ]);

        if (! empty($validated['lead_id'])) {
            $lead = CrmLead::findOrFail((int) $validated['lead_id']);
            if (! CrmAccess::canAccessLead($user, $lead, true)) {
                return $this->error('Unauthorized', 403);
            }
        }

        $note = CrmNote::create([
            'company_id' => $user->company_id,
            'lead_id' => $validated['lead_id'] ?? null,
            'partner_id' => $validated['partner_id'] ?? null,
            'author_id' => $user->id,
            'type' => $validated['type'] ?? 'internal_note',
            'subject' => $validated['subject'] ?? null,
            'body' => $validated['body'],
            'is_pinned' => (bool) ($validated['is_pinned'] ?? false),
        ]);

        CrmAudit::log('note_created', 'crm_note', $note->id, null, CrmAudit::snapshot($note), $user->id, $user->company_id);

        return $this->success($note->load(['author', 'attachments']), 'Note added', 201);
    }

    public function timeline(Request $request, CrmLead $lead)
    {
        if (! CrmAccess::canAccessLead($request->user(), $lead)) {
            return $this->error('Unauthorized', 403);
        }

        $notes = CrmNote::where('lead_id', $lead->id)->with('author')->get()->map(fn ($n) => [
            'kind' => 'note',
            'id' => $n->id,
            'title' => $n->subject ?: ucfirst(str_replace('_', ' ', $n->type)),
            'body' => $n->body,
            'actor' => $n->author?->name,
            'occurred_at' => $n->created_at?->toISOString(),
        ]);

        $activities = CrmActivity::where('lead_id', $lead->id)->with('user')->get()->map(fn ($a) => [
            'kind' => 'activity',
            'id' => $a->id,
            'title' => "[{$a->status}] {$a->summary}",
            'body' => $a->outcome ?: $a->description,
            'actor' => $a->user?->name,
            'occurred_at' => ($a->completed_at ?? $a->due_at ?? $a->created_at)?->toISOString(),
        ]);

        $stages = CrmStageHistory::where('lead_id', $lead->id)->with(['fromStage', 'toStage', 'changedBy'])->get()->map(fn ($s) => [
            'kind' => 'stage_change',
            'id' => $s->id,
            'title' => 'Stage: '.($s->fromStage?->name ?? 'None').' → '.($s->toStage?->name ?? 'Unknown'),
            'body' => $s->reason,
            'actor' => $s->changedBy?->name,
            'occurred_at' => $s->occurred_at?->toISOString(),
        ]);

        $assignments = CrmAssignmentHistory::where('lead_id', $lead->id)->with(['fromUser', 'toUser', 'assignedBy'])->get()->map(fn ($a) => [
            'kind' => 'assignment',
            'id' => $a->id,
            'title' => 'Assigned to '.($a->toUser?->name ?? 'Unassigned')." ({$a->assignment_type})",
            'body' => $a->note,
            'actor' => $a->assignedBy?->name,
            'occurred_at' => $a->occurred_at?->toISOString(),
        ]);

        $merged = $notes->concat($activities)->concat($stages)->concat($assignments)
            ->sortByDesc('occurred_at')
            ->values();

        return $this->success($merged);
    }

    public function attachments(Request $request)
    {
        $query = CrmAttachment::query()
            ->where('company_id', $request->user()->company_id)
            ->with(['lead:id,name', 'partner:id,name'])
            ->latest();
        if ($request->filled('lead_id')) {
            $query->where('lead_id', (int) $request->input('lead_id'));
        }

        return $this->success($query->paginate(min(100, max(1, (int) $request->input('per_page', 30)))));
    }

    public function uploadAttachment(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'file' => 'required|file|max:5120',
            'lead_id' => 'nullable|exists:crm_leads,id',
            'partner_id' => 'nullable|exists:res_partners,id',
            'note_id' => 'nullable|exists:crm_notes,id',
        ]);

        if (! empty($validated['lead_id'])) {
            $lead = CrmLead::findOrFail((int) $validated['lead_id']);
            if (! CrmAccess::canAccessLead($user, $lead, true)) {
                return $this->error('Unauthorized', 403);
            }
        }

        $attachment = $this->attachmentService->store($request->file('file'), $validated, $user);

        return $this->success($attachment, 'Attachment uploaded', 201);
    }

    public function downloadAttachment(Request $request, CrmAttachment $attachment)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $attachment->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        if ($attachment->lead_id) {
            $lead = CrmLead::withoutGlobalScopes()->find($attachment->lead_id);
            if ($lead && ! CrmAccess::canAccessLead($user, $lead)) {
                return $this->error('Unauthorized', 403);
            }
        }

        if (! Storage::disk('local')->exists($attachment->stored_name)) {
            return $this->error('Attachment file not found.', 404);
        }

        return Storage::disk('local')->download(
            $attachment->stored_name,
            $this->attachmentService->sanitizedDownloadName($attachment)
        );
    }

    public function followers(Request $request)
    {
        $validated = $request->validate([
            'res_type' => 'required|in:lead,partner',
            'res_id' => 'required|integer',
        ]);

        $followers = CrmFollower::where('company_id', $request->user()->company_id)
            ->where('res_type', $validated['res_type'])
            ->where('res_id', (int) $validated['res_id'])
            ->with('user')
            ->get();

        return $this->success($followers);
    }

    public function toggleFollower(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'res_type' => 'required|in:lead,partner',
            'res_id' => 'required|integer',
            'user_id' => 'nullable|exists:users,id',
            'reason' => 'nullable|string|max:150',
        ]);

        $targetUserId = (int) ($validated['user_id'] ?? $user->id);
        $existing = CrmFollower::where('company_id', $user->company_id)
            ->where('res_type', $validated['res_type'])
            ->where('res_id', (int) $validated['res_id'])
            ->where('user_id', $targetUserId)
            ->first();

        if ($existing) {
            $existing->delete();

            return $this->success(['following' => false]);
        }

        $follower = CrmFollower::create([
            'company_id' => $user->company_id,
            'res_type' => $validated['res_type'],
            'res_id' => (int) $validated['res_id'],
            'user_id' => $targetUserId,
            'reason' => $validated['reason'] ?? 'manual',
        ]);

        return $this->success(['following' => true, 'follower' => $follower->load('user')], 'Follower added', 201);
    }

    public function notifications(Request $request)
    {
        $user = $request->user();
        $items = HrNotification::withoutGlobalScopes()
            ->where('company_id', $user->company_id)
            ->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id)->orWhereNull('user_id');
            })
            ->where('entity_type', 'like', 'crm_%')
            ->latest()
            ->limit(30)
            ->get();

        return $this->success($items);
    }
}
