<?php

// Subprocess harness for synthetic PostgreSQL races. Never read a real database.
use App\Models\User;
use App\Modules\Catalog\Actions\SaveArtistProfile;
use App\Modules\Catalog\Actions\SaveRecording;
use App\Modules\Catalog\Actions\SaveRelease;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\Documents\Actions\UploadDocumentVersion;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\IdentityAccess\Actions\AcceptResourceInvitation;
use App\Modules\IdentityAccess\Actions\AcceptTeamInvitation;
use App\Modules\IdentityAccess\Actions\CreateWorkspace;
use App\Modules\IdentityAccess\Actions\ManageTeamInvitation;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Actions\RevokeMembership;
use App\Modules\IdentityAccess\Actions\ShareDocumentVersion;
use App\Modules\IdentityAccess\Actions\TransferOwnership;
use App\Modules\IdentityAccess\Data\SensitiveProof;
use App\Modules\IdentityAccess\Models\ResourceInvitation;
use App\Modules\IdentityAccess\Models\TeamInvitation;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\TenantContext;
use App\Modules\Parties\Actions\SavePartyConnection;
use App\Modules\Parties\Actions\SaveTenantParty;
use App\Modules\Parties\Data\ConnectionKind;
use App\Modules\Rights\Actions\ReviewCompositionAdministration;
use App\Modules\Rights\Actions\ReviewCompositionOwnership;
use App\Modules\Rights\Actions\ReviewMasterOwnership;
use App\Modules\Rights\Actions\SaveCompositionAdministration;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Actions\SaveMasterOwnership;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\SyntheticDocumentEnvironment;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.database') !== 'ascanio_test'
    || config('database.connections.pgsql.url')) {
    throw new RuntimeException('Concurrency harness requires the dedicated test database.');
}

[$script, $operation, $userId, $targetId, $value, $barrier, $worker] = $argv;
$app->bind(RecordAudit::class, fn () => new class extends RecordAudit
{
    public function execute(User $actor, Tenant $tenant, string $action, string $type, string $id, array $changes): void
    {
        parent::execute($actor, $tenant, $action, $type, $id, $changes);
        usleep(150000); // Hold mutation locks long enough to overlap the other worker.
    }
});
file_put_contents($barrier.'/'.$worker.'.ready', 'ready');
$deadline = microtime(true) + 15;

while (! is_file($barrier.'/go')) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Race barrier timed out.');
    }

    usleep(10000);
}

try {
    $user = User::findOrFail($userId);

    if (in_array($operation, ['append-document', 'admit-document'], true)) {
        SyntheticDocumentEnvironment::configure(false);
        if ($operation === 'admit-document') {
            config(['documents.app_limit_bytes' => 100]);
        }
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $version = $app->make(UploadDocumentVersion::class)->execute($user, $tenant, $operation === 'append-document' ? $value : null, [
            'title' => 'Synthetic concurrent document', 'upload_key' => (string) Str::uuid(),
            'expected_version' => $operation === 'append-document' ? 1 : null,
        ], UploadedFile::fake()->createWithContent('race.txt', str_repeat('x', 60)));
        echo json_encode(['result' => 'ok', 'id' => $version->id]);
    } elseif (in_array($operation, ['edit-recording', 'edit-artist'], true)) {
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        if ($operation === 'edit-recording') {
            $record = $app->make(SaveRecording::class)->execute($user, $tenant, $value, ['title' => 'Grabación concurrente '.$worker, 'contributors' => [], 'version' => 1]);
        } else {
            $record = $app->make(SaveArtistProfile::class)->execute($user, $tenant, $value, ['name' => 'Perfil concurrente '.$worker, 'kind' => 'group', 'aliases' => [], 'members' => [], 'version' => 1]);
        }
        echo json_encode(['result' => 'ok', 'id' => $record->id]);
    } elseif ($operation === 'edit-release') {
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $tracks = DB::table('release_recordings')->where('tenant_id', $targetId)->where('release_id', $value)->get(['id', 'recording_id', 'disc_number', 'position'])->map(fn ($t) => ['id' => $t->id, 'recording_id' => $t->recording_id, 'disc_number' => 2, 'position' => 1])->all();
        $release = $app->make(SaveRelease::class)->execute($user, $tenant, $value, ['title' => 'Release concurrente '.$worker, 'version' => 1, 'tracks' => $tracks]);
        echo json_encode(['result' => 'ok', 'id' => $release->id]);
    } elseif (in_array($operation, ['edit-relationship', 'edit-affiliation'], true)) {
        $kind = $operation === 'edit-relationship' ? ConnectionKind::Relationship : ConnectionKind::Affiliation;
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $model = $kind->model();
        $record = $model::query()->where('tenant_id', $targetId)->findOrFail($value);
        $fields = $kind === ConnectionKind::Relationship ? ['representative_id', 'represented_id', 'relationship_type'] : ['tenant_party_id', 'organization_id', 'affiliation_type'];
        $result = $app->make(SavePartyConnection::class)->execute($user, $tenant, $kind, $value, [...$record->only($fields), 'version' => 1, 'source_note' => 'Edición concurrente '.$worker]);
        echo json_encode(['result' => 'ok', 'id' => $result->id]);

    } elseif (in_array($operation, ['confirm-ownership', 'activate-ownership'], true)) {
        SyntheticDocumentEnvironment::configure(false);
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $revision = DB::table('composition_ownership_revisions')->where('tenant_id', $tenant->id)->where('ownership_id', $value)->orderByDesc('version')->first();
        $snapshot = json_decode($revision->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $data = ['version' => $revision->version, 'revision_id' => $revision->id, 'payload_sha256' => $revision->payload_sha256, 'request_key' => (string) Str::uuid()];
        if ($operation === 'confirm-ownership') {
            $conditions = [];
            foreach ($snapshot['evidence_version_ids'] as $id) {
                foreach (['signature', 'representation', 'other'] as $code) {
                    $conditions[] = ['document_version_id' => $id, 'code' => $code, 'decision' => 'not_applicable', 'justification' => 'Fuente sintética sin este requisito declarado.'];
                }
            }
            $data += ['decision' => 'confirmed', 'conditions' => $conditions, 'justification' => 'Revisión documental sintética concurrente, sin efecto legal.'];
        }
        $user = $user->fresh();
        $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
        $app->make(ReviewCompositionOwnership::class)->execute($user, $tenant, $value, $data, new SensitiveProof('password', $code), $operation === 'activate-ownership');
        echo json_encode(['result' => 'ok', 'id' => $value]);
    } elseif (in_array($operation, ['confirm-master-ownership', 'activate-master-ownership'], true)) {
        SyntheticDocumentEnvironment::configure(false);
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $revision = DB::table('master_ownership_revisions')->where('tenant_id', $tenant->id)->where('ownership_id', $value)->orderByDesc('version')->first();
        $snapshot = json_decode($revision->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $data = ['version' => $revision->version, 'revision_id' => $revision->id, 'payload_sha256' => $revision->payload_sha256, 'request_key' => (string) Str::uuid()];
        if ($operation === 'confirm-master-ownership') {
            $conditions = [];
            foreach ($snapshot['evidence_version_ids'] as $id) {
                foreach (['signature', 'representation', 'other'] as $code) {
                    $conditions[] = ['document_version_id' => $id, 'code' => $code, 'decision' => 'not_applicable', 'justification' => 'Fuente sintética sin este requisito declarado.'];
                }
            }
            $data += ['decision' => 'confirmed', 'conditions' => $conditions, 'justification' => 'Revisión documental sintética concurrente, sin efecto legal.'];
        }
        $user = $user->fresh();
        $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
        $app->make(ReviewMasterOwnership::class)->execute($user, $tenant, $value, $data, new SensitiveProof('password', $code), $operation === 'activate-master-ownership');
        echo json_encode(['result' => 'ok', 'id' => $value]);
    } elseif (in_array($operation, ['confirm-administration', 'activate-administration'], true)) {
        SyntheticDocumentEnvironment::configure(false);
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $revision = DB::table('composition_administration_revisions')->where('tenant_id', $tenant->id)->where('administration_id', $value)->orderByDesc('version')->first();
        $snapshot = json_decode($revision->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $data = ['version' => $revision->version, 'revision_id' => $revision->id, 'payload_sha256' => $revision->payload_sha256, 'request_key' => (string) Str::uuid()];
        if ($operation === 'confirm-administration') {
            $conditions = [];
            foreach ($snapshot['evidence_version_ids'] as $id) {
                foreach (['signature', 'representation', 'other'] as $code) {
                    $conditions[] = ['document_version_id' => $id, 'code' => $code, 'decision' => 'not_applicable', 'justification' => 'Fuente sintética sin este requisito declarado.'];
                }
            }
            $data += ['decision' => 'confirmed', 'conditions' => $conditions, 'justification' => 'Revisión documental sintética concurrente, sin efecto legal.'];
        }
        $user = $user->fresh();
        $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
        $app->make(ReviewCompositionAdministration::class)->execute($user, $tenant, $value, $data, new SensitiveProof('password', $code), $operation === 'activate-administration');
        echo json_encode(['result' => 'ok', 'id' => $value]);
    } elseif ($operation === 'edit-administration') {
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $result = $app->make(SaveCompositionAdministration::class)->execute($user, $tenant, $value, ['version' => 1, 'administrator_party_id' => null, 'percentage' => '33.333333', 'territory_mode' => 'unspecified', 'country_codes' => [], 'valid_from' => null, 'end_mode' => 'unspecified', 'valid_until' => null, 'source_note' => 'Concurrent administration draft '.$worker]);
        echo json_encode(['result' => 'ok', 'id' => $result->id]);
    } elseif ($operation === 'edit-ownership') {
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $result = $app->make(SaveCompositionOwnership::class)->execute($user, $tenant, $value, ['version' => 1, 'holders' => [], 'territory_mode' => 'worldwide', 'country_codes' => [], 'valid_from' => '2027-01-01', 'end_mode' => 'open', 'valid_until' => null, 'source_note' => 'Concurrent draft '.$worker]);
        echo json_encode(['result' => 'ok', 'id' => $result->id]);
    } elseif ($operation === 'edit-master-ownership') {
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $result = $app->make(SaveMasterOwnership::class)->execute($user, $tenant, $value, ['version' => 1, 'holders' => [], 'territory_mode' => 'worldwide', 'country_codes' => [], 'valid_from' => '2027-01-01', 'end_mode' => 'open', 'valid_until' => null, 'source_note' => 'Concurrent draft '.$worker]);
        echo json_encode(['result' => 'ok', 'id' => $result->id]);
    } elseif ($operation === 'edit-work') {
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $credits = DB::table('work_contributors as c')->join('contributor_roles as r', 'r.id', '=', 'c.contributor_role_id')->where('c.tenant_id', $targetId)->where('c.work_id', $value)->orderBy('c.position')->get(['c.tenant_party_id', 'c.credited_name', 'r.code as role_code'])->map(fn ($c) => (array) $c)->all();
        $work = $app->make(SaveWork::class)->execute($user, $tenant, $value, ['title' => 'Edición de obra concurrente '.$worker, 'alternate_titles' => [], 'contributors' => $credits, 'version' => 1]);
        echo json_encode(['result' => 'ok', 'id' => $work->id]);
    } elseif ($operation === 'edit-party') {
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $party = $app->make(SaveTenantParty::class)->execute($user, $tenant, $value, [
            'kind' => 'person', 'display_name' => 'Edición concurrente '.$worker,
            'business_type_codes' => [], 'identifiers' => [], 'version' => 1,
        ]);
        echo json_encode(['result' => 'ok', 'id' => $party->id]);
    } elseif ($operation === 'accept-resource') {
        $invitation = ResourceInvitation::query()->where('tenant_id', $targetId)->findOrFail($value);
        $app->make(AcceptResourceInvitation::class)->execute($user, ['id' => $value, 'hash' => $invitation->token_hash, 'until' => time() + 3600]);
        echo json_encode(['result' => 'ok']);
    } elseif ($operation === 'revoke-resource') {
        $tenant = Tenant::findOrFail($targetId);
        $invitation = ResourceInvitation::query()->where('tenant_id', $targetId)->findOrFail($value);
        $version = DocumentVersion::query()->where('tenant_id', $targetId)->findOrFail($invitation->document_version_id);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $app->make(ShareDocumentVersion::class)->manage($user, $tenant, $version->document_id, $value, false);
        echo json_encode(['result' => 'ok']);
    } elseif ($operation === 'accept-invite') {
        $invitation = TeamInvitation::query()->where('tenant_id', $targetId)->findOrFail($value);
        $app->make(AcceptTeamInvitation::class)->execute($user, ['id' => $value, 'hash' => $invitation->token_hash, 'until' => time() + 3600]);
        echo json_encode(['result' => 'ok']);
    } elseif ($operation === 'revoke-invite') {
        $tenant = Tenant::findOrFail($targetId);
        $app->make(TenantContext::class)->establish($tenant, $tenant->memberships()->where('user_id', $userId)->sole());
        $proof = new SensitiveProof('password', (new Google2FA)->getCurrentOtp(decrypt($user->two_factor_secret)));
        $app->make(ManageTeamInvitation::class)->execute($user, $tenant, $value, false, $proof);
        echo json_encode(['result' => 'ok']);
    } elseif ($operation === 'create') {
        $tenant = $app->make(CreateWorkspace::class)->execute($user, ['name' => 'Concurrent synthetic', 'locale' => 'es', 'timezone' => 'UTC'], $value);
        echo json_encode(['result' => 'ok', 'id' => $tenant->id]);
    } elseif (in_array($operation, ['revoke', 'transfer'], true)) {
        $tenant = Tenant::findOrFail($targetId);
        $member = $tenant->memberships()->where('user_id', $userId)->firstOrFail();
        $app->make(TenantContext::class)->establish($tenant, $member);
        $proof = new SensitiveProof('password', (new Google2FA)->getCurrentOtp(decrypt($user->two_factor_secret)));
        $app->make($operation === 'transfer' ? TransferOwnership::class : RevokeMembership::class)->execute($user, $tenant, $value, $proof);
        echo json_encode(['result' => 'ok']);
    } elseif ($operation === 'suspend') {
        DB::transaction(function () use ($user) {
            $user->forceFill(['status' => 'suspended'])->save();
            usleep(150000);
        });
        echo json_encode(['result' => 'ok']);
    } else {
        throw new RuntimeException('Unknown race operation.');
    }
} catch (AuthorizationException|ValidationException $exception) {
    echo json_encode(['result' => 'denied']);
} catch (PDOException $exception) {
    if ($exception->errorInfo[0] !== '23514') {
        throw $exception;
    }

    echo json_encode(['result' => 'denied']);
} finally {
    $app->make(TenantContext::class)->clear();
}
