<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Documents\Actions\UploadDocumentVersion;
use App\Modules\Documents\Jobs\ScanDocumentVersion;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\Rights\Actions\ReviewCompositionAdministration;
use App\Modules\Rights\Models\CompositionAdministration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

trait AdministrationReviewFixtures
{
    private function administrationReviewScenario(array $overrides = [], array $sourceScope = []): array
    {
        [$owner,$tenant,$source,$sourceReviewer,$sourceDoc,$mandant,$administrator,$values] = $this->administrationScenario($sourceScope);
        Queue::fake();
        $document = app(UploadDocumentVersion::class)->execute($owner, $tenant, null, ['title' => 'Mandato sintético R1-C.2', 'upload_key' => (string) Str::uuid()], UploadedFile::fake()->createWithContent('mandate-review.txt', 'Separate synthetic mandate evidence, expressly selected for administration.'));
        app()->call([Queue::pushed(ScanDocumentVersion::class)->first(fn ($j) => $j->versionId === $document->id), 'handle']);
        $values = [...$values, 'territory_mode' => 'countries', 'country_codes' => ['CO'], 'valid_from' => now()->setTimezone($tenant->timezone)->toDateString(), 'end_mode' => 'date', 'valid_until' => now()->setTimezone($tenant->timezone)->addDays(10)->toDateString(), 'evidence_version_ids' => [$document->id], 'requirements' => [], ...$overrides];
        $record = $this->administrationSave($owner, $tenant, $values);
        $reviewer = $this->administrationReviewer($tenant);

        return [$owner, $tenant, $record, $reviewer, $document, $values, $source, $mandant, $administrator];
    }

    private function administrationReviewer(Tenant $tenant, array $caps = []): User
    {
        $user = User::factory()->create();
        $this->memberFor($tenant, $user, $caps ?: ['tenant.view', 'catalog.work.view', 'rights.composition.view', 'rights.composition_administration.view', 'rights.composition_administration.confirm', 'rights.composition_administration.activate', 'documents.view', 'documents.download']);

        return $user;
    }

    private function administrationRequest(CompositionAdministration $record, bool $activate = false): array
    {
        $r = DB::table('composition_administration_revisions')->where('tenant_id', $record->tenant_id)->where('administration_id', $record->id)->where('version', $record->fresh()->version)->sole();
        $data = ['version' => $r->version, 'revision_id' => $r->id, 'payload_sha256' => $r->payload_sha256, 'request_key' => (string) Str::uuid()];
        if ($activate) {
            return $data;
        }
        $snapshot = json_decode($r->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $conditions = [];
        foreach ($snapshot['evidence_version_ids'] as $id) {
            foreach (['signature', 'representation', 'other'] as $code) {
                $conditions[] = ['document_version_id' => $id, 'code' => $code, 'decision' => 'not_applicable', 'justification' => 'La fuente sintética revisada no declara este requisito.'];
            }
        }

        return [...$data, 'decision' => 'confirmed', 'conditions' => $conditions, 'justification' => 'Revisión interna documentada del mandato exacto sintético.'];
    }

    private function administrationTransition(User $actor, Tenant $tenant, CompositionAdministration $record, bool $activate = false, ?array $data = null): CompositionAdministration
    {
        $this->selectOwnershipActor($actor, $tenant);

        return app(ReviewCompositionAdministration::class)->execute($actor, $tenant, $record->id, $data ?? $this->administrationRequest($record, $activate), $this->proofFor($actor), $activate);
    }
}
