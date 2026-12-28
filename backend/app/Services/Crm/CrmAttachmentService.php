<?php

namespace App\Services\Crm;

use App\Models\CrmAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Private CRM attachment storage with MIME allowlist, 5 MB limit, and
 * tenant-verified downloads.
 */
class CrmAttachmentService
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const ALLOWED_MIMES = [
        'application/pdf',
        'image/png',
        'image/jpeg',
        'image/webp',
        'text/plain',
        'text/csv',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public function store(UploadedFile $file, array $meta, User $actor): CrmAttachment
    {
        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                'file' => ["Unsupported file type ({$mime})."],
            ]);
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                'file' => ['Attachment exceeds the 5 MB size limit.'],
            ]);
        }

        $companyId = (int) $actor->company_id;
        $ext = preg_replace('/[^a-zA-Z0-9]/', '', (string) $file->getClientOriginalExtension());
        $storedName = Str::uuid()->toString().($ext ? ".{$ext}" : '');
        $relativeDir = "crm/{$companyId}";

        Storage::disk('local')->putFileAs($relativeDir, $file, $storedName);

        $attachment = CrmAttachment::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'lead_id' => $meta['lead_id'] ?? null,
            'partner_id' => $meta['partner_id'] ?? null,
            'note_id' => $meta['note_id'] ?? null,
            'original_name' => basename((string) $file->getClientOriginalName()),
            'stored_name' => "{$relativeDir}/{$storedName}",
            'mime_type' => $mime,
            'size_bytes' => (int) $file->getSize(),
            'uploaded_by' => $actor->id,
        ]);

        CrmAudit::log('attachment_uploaded', 'crm_attachment', $attachment->id, null, CrmAudit::snapshot($attachment), $actor->id, $companyId);

        return $attachment;
    }

    public function sanitizedDownloadName(CrmAttachment $attachment): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9._-]/', '_', $attachment->original_name);

        return $clean !== '' ? $clean : 'attachment';
    }
}
