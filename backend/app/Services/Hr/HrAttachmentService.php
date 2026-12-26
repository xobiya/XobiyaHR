<?php

namespace App\Services\Hr;

use App\Exceptions\HrWorkflowException;
use App\Models\Hr\HrAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Private HR file storage. Files are never publicly linked: downloads always go
 * through an authenticated controller that checks tenant and confidentiality rules.
 */
class HrAttachmentService
{
    private const ALLOWED_MIMES = [
        'application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/plain', 'text/csv',
    ];

    public function store(
        UploadedFile $file,
        int $companyId,
        string $category,
        ?int $employeeId = null,
        bool $confidential = false,
        ?int $uploadedBy = null
    ): HrAttachment {
        if (! $file->isValid()) {
            throw new HrWorkflowException('Uploaded file is not valid.');
        }
        if ($file->getSize() > 5 * 1024 * 1024) {
            throw new HrWorkflowException('File exceeds the 5 MB limit.');
        }
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new HrWorkflowException('File type is not allowed.');
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $stored = Str::uuid()->toString().'.'.$ext;
        $dir = storage_path('app/private/hr/'.$companyId);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file->move($dir, $stored);

        return HrAttachment::create([
            'company_id' => $companyId,
            'employee_id' => $employeeId,
            'category' => $category,
            'original_name' => $file->getClientOriginalName(),
            'stored_name' => $stored,
            'mime_type' => $mime,
            'size_bytes' => $file->getSize(),
            'uploaded_by' => $uploadedBy,
            'is_confidential' => $confidential,
        ]);
    }

    public function path(HrAttachment $attachment): string
    {
        return storage_path('app/private/hr/'.$attachment->company_id.'/'.$attachment->stored_name);
    }

    public function delete(HrAttachment $attachment): void
    {
        $path = $this->path($attachment);
        if (is_file($path)) {
            @unlink($path);
        }
        $attachment->delete();
    }
}
