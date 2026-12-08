<?php

namespace App\Modules\Documents\Queries;

use App\Models\User;
use App\Modules\Documents\Data\DocumentFileUnavailable;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Storage\PrivateDocumentStore;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ReviewEvidence
{
    public function __construct(private PrivateDocumentStore $store, private RecordAudit $audit) {}

    // Called inside the consumer's transaction. Returns bounded metadata only;
    // verified copies never escape and no public URL/storage path is projected.
    public function assertAvailable(User $actor, Tenant $tenant, array $ids): void
    {
        Gate::forUser($actor)->authorize('viewAny', [Document::class, $tenant]);
        $versions = DocumentVersion::query()->where('tenant_id', $tenant->id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if (! $ids || $versions->count() !== count($ids)) {
            throw ValidationException::withMessages(['evidence' => 'Se requiere al menos una fuente exacta disponible.']);
        }
        foreach ($versions as $version) {
            $document = Document::query()->where('tenant_id', $tenant->id)->findOrFail($version->document_id);
            Gate::forUser($actor)->authorize('download', [$document, $tenant]);
            if ($version->scan_status !== 'clean') {
                throw ValidationException::withMessages(['evidence' => 'Una fuente no está limpia o disponible.']);
            }
            try {
                $stream = $this->store->verifiedStream($version);
                fclose($stream);
            } catch (DocumentFileUnavailable) {
                throw ValidationException::withMessages(['evidence' => 'No se pudo verificar el archivo y checksum de una fuente. Revisa su descarga en Documents.']);
            }
            $this->audit->execute($actor, $tenant, 'document.review_verified', 'document_version', $version->id, ['number' => $version->number]);
        }
    }
}
