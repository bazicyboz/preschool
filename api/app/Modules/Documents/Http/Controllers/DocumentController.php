<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Crm\Models\Lead;
use App\Modules\Documents\Models\Document;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentAccess;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Files attached to a student, guardian, staff member, application or lead.
 * Stored on a private disk (DOCUMENTS_DISK: local in development, s3 in
 * production), checked for type and size, hashed, and downloaded only after
 * a permission check. Reads of sensitive files are audited.
 */
class DocumentController
{
    private const MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/heic', 'image/webp',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

    private const SENSITIVE_CATEGORIES = ['emirates_id', 'passport', 'visa', 'medical', 'birth_certificate', 'vaccination'];

    private const OWNERS = [
        'STUDENT' => [Student::class, 'students.student.read'],
        'GUARDIAN' => [Guardian::class, 'students.family.read'],
        'STAFF' => [Staff::class, 'staff.staff.read'],
        'APPLICATION' => [AdmissionApplication::class, 'admissions.application.read'],
        'LEAD' => [Lead::class, 'crm.lead.read'],
    ];

    public function __construct(private StudentAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'owner_type' => ['required', Rule::in(array_keys(self::OWNERS))],
            'owner_id' => ['required', 'uuid'],
        ]);
        $this->authorizeOwner($request, $data['owner_type'], $data['owner_id']);

        return response()->json(['data' => Document::query()->where('owner_type', $data['owner_type'])->where('owner_id', $data['owner_id'])
            ->latest()->get()->makeHidden('storage_key')]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'owner_type' => ['required', Rule::in(array_keys(self::OWNERS))],
            'owner_id' => ['required', 'uuid'],
            'category' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'],
            'file' => ['required', 'file', 'max:10240', 'mimetypes:'.implode(',', self::MIME_TYPES)],
            'expires_on' => ['nullable', 'date'],
        ]);
        $this->authorizeOwner($request, $data['owner_type'], $data['owner_id']);

        $file = $request->file('file');
        $tenantId = TenantContext::current()->id();
        $key = sprintf('tenants/%s/%s/%s/%s.%s', $tenantId, strtolower($data['owner_type']), $data['owner_id'], Str::uuid(), $file->guessExtension() ?: 'bin');
        Storage::disk($this->disk())->putFileAs(dirname($key), $file, basename($key));

        $document = Document::query()->create([
            'owner_type' => $data['owner_type'],
            'owner_id' => $data['owner_id'],
            'category' => $data['category'],
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'storage_key' => $key,
            'checksum_sha_256' => hash_file('sha256', $file->getRealPath()),
            'is_sensitive' => in_array($data['category'], self::SENSITIVE_CATEGORIES, true),
            'scan_status' => 'PENDING',
            'expires_on' => $data['expires_on'] ?? null,
            'uploaded_by_id' => $request->user()->id,
        ]);

        return response()->json(['data' => $document->makeHidden('storage_key')], 201);
    }

    public function download(Request $request, Document $document): Response
    {
        $this->authorizeOwner($request, $document->owner_type, $document->owner_id);
        if ($document->is_sensitive) {
            AuditLogger::write('VIEW_SENSITIVE', 'Document', $document->id, $document->tenant_id, after: ['category' => $document->category]);
        }

        $disk = Storage::disk($this->disk());
        if ($disk->providesTemporaryUrls() && $this->disk() !== 'local') {
            return response()->json(['data' => ['url' => $disk->temporaryUrl($document->storage_key, now()->addMinutes(5))]]);
        }

        return $disk->download($document->storage_key, $document->file_name, ['Content-Type' => $document->mime_type]);
    }

    public function destroy(Request $request, Document $document): JsonResponse
    {
        $this->authorizeOwner($request, $document->owner_type, $document->owner_id);
        $document->delete(); // soft delete; the file is removed by the retention job

        return response()->json(null, 204);
    }

    private function authorizeOwner(Request $request, string $type, string $id): void
    {
        [$model, $permission] = self::OWNERS[$type] ?? abort(404);
        $owner = $model::query()->find($id) ?? abort(404);

        abort_unless($request->user()->hasPermission($permission), 403, __('messages.forbidden'));
        abort_unless(TenantContext::current()->canAccessSchool($owner->school_id ?? null), 404);
        if ($owner instanceof Student) {
            abort_unless($this->access->apply(Student::query()->whereKey($id))->exists(), 404);
        }
    }

    private function disk(): string
    {
        return (string) config('filesystems.documents_disk', 'local');
    }
}
