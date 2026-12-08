<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\Documents\Actions\UploadDocumentVersion;
use App\Modules\Documents\Jobs\ScanDocumentVersion;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Parties\Actions\SaveTenantParty;
use App\Modules\Rights\Actions\ReviewCompositionOwnership;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Models\CompositionOwnership;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

trait OwnershipReviewFixtures
{
    private function selectOwnershipActor(User $actor, Tenant $tenant): void
    {
        app(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $actor->id)->sole());
    }

    private function ownershipScenario(array $overrides = []): array
    {
        $owner = User::factory()->create();
        $tenant = $this->workspaceFor($owner);
        $this->selectOwnershipActor($owner, $tenant);
        $party = app(SaveTenantParty::class)->execute($owner, $tenant, null, ['kind' => 'person', 'display_name' => 'Titular sintético sin cuenta', 'identifiers' => [], 'business_type_codes' => []]);
        $work = app(SaveWork::class)->execute($owner, $tenant, null, ['title' => 'Composición R1-A.2 sin grabación', 'alternate_titles' => [], 'contributors' => []]);
        if (! config('documents.uploads_enabled')) {
            SyntheticDocumentEnvironment::configure();
        }
        Queue::fake();
        $document = app(UploadDocumentVersion::class)->execute($owner, $tenant, null, ['title' => 'Fuente sintética R1-A.2', 'upload_key' => (string) Str::uuid()], UploadedFile::fake()->createWithContent('review.txt', 'Synthetic ownership evidence for isolated internal review.'));
        app()->call([Queue::pushed(ScanDocumentVersion::class)->first(fn ($j) => $j->versionId === $document->id), 'handle']);
        $this->selectOwnershipActor($owner, $tenant);
        $values = ['work_id' => $work->id, 'holders' => [['tenant_party_id' => $party->id, 'percentage' => '100']], 'territory_mode' => 'countries', 'country_codes' => ['CO'], 'valid_from' => now()->setTimezone($tenant->timezone)->subDay()->toDateString(), 'end_mode' => 'open', 'valid_until' => null, 'source_note' => 'Fuente sintética pendiente de revisión independiente.', 'evidence_version_ids' => [$document->id], 'requirements' => []];
        $record = app(SaveCompositionOwnership::class)->execute($owner, $tenant, null, [...$values, ...$overrides]);
        $reviewer = $this->ownershipReviewer($tenant);

        return [$owner, $tenant, $record, $reviewer, $document, $values];
    }

    private function ownershipReviewer(Tenant $tenant, array $permissions = []): User
    {
        $reviewer = User::factory()->create();
        $this->memberFor($tenant, $reviewer, $permissions ?: ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition.confirm', 'rights.composition.activate', 'documents.view', 'documents.download']);

        return $reviewer;
    }

    private function ownershipRequest(CompositionOwnership $record, bool $activate = false): array
    {
        $revision = DB::table('composition_ownership_revisions')->where('tenant_id', $record->tenant_id)->where('ownership_id', $record->id)->where('version', $record->fresh()->version)->sole();
        $snapshot = json_decode($revision->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $base = ['version' => $revision->version, 'revision_id' => $revision->id, 'payload_sha256' => $revision->payload_sha256, 'request_key' => (string) Str::uuid()];
        if ($activate) {
            return $base;
        }
        $conditions = [];
        foreach ($snapshot['evidence_version_ids'] as $id) {
            foreach (['signature', 'representation', 'other'] as $code) {
                $conditions[] = ['document_version_id' => $id, 'code' => $code, 'decision' => 'not_applicable', 'justification' => 'Fuente sintética examinada; no declara este requisito.'];
            }
        }

        return [...$base, 'decision' => 'confirmed', 'conditions' => $conditions, 'justification' => 'Revisión interna de la fuente exacta sintética y de la distribución declarada.'];
    }

    private function ownershipTransition(User $actor, Tenant $tenant, CompositionOwnership $record, bool $activate = false, ?array $values = null): CompositionOwnership
    {
        $this->selectOwnershipActor($actor, $tenant);
        $proof = $this->proofFor($actor);

        return app(ReviewCompositionOwnership::class)->execute($actor, $tenant, $record->id, $values ?? $this->ownershipRequest($record, $activate), $proof, $activate);
    }
}
