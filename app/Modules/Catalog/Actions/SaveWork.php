<?php

namespace App\Modules\Catalog\Actions;

use App\Models\User;
use App\Modules\Catalog\Data\WorkInput;
use App\Modules\Catalog\Models\Work;
use App\Modules\Catalog\Queries\WorkAccess;
use App\Modules\IdentityAccess\Actions\RecordAudit;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use App\Modules\Parties\Models\TenantParty;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaveWork
{
    public function __construct(private RecordAudit $audit, private WorkAccess $access, private WorkspaceAccess $memberships) {}

    public function execute(User $actor, Tenant $tenant, ?string $id, array $values): Work
    {
        return DB::transaction(function () use ($actor, $tenant, $id, $values) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            // Authorize before resolving local counterpart references.
            $work = $id ? $this->access->listing($actor, $tenant)->lockForUpdate()->findOrFail($id) : null;
            Gate::forUser($actor)->authorize($work ? 'update' : 'create', $work ? [$work, $tenant] : [Work::class, $tenant]);
            if (! $this->memberships->allows($actor, $tenant, 'parties.view')) {
                $allowed = $work ? DB::table('work_contributors')->where('tenant_id', $tenant->id)->where('work_id', $work->id)->pluck('tenant_party_id')->all() : [];
                foreach (is_array($values['contributors'] ?? null) ? $values['contributors'] : [] as $credit) {
                    if (! is_array($credit) || ! in_array($credit['tenant_party_id'] ?? null, $allowed, true)) {
                        throw ValidationException::withMessages(['contributors' => 'Necesitas acceso a contrapartes para añadir una referencia nueva.']);
                    }
                }
            }
            $values = WorkInput::validate($values, $tenant->id, $work !== null);
            if ($work && $work->version !== (int) $values['version']) {
                throw ValidationException::withMessages(['version' => 'La obra cambió. Recarga y revisa su versión actual antes de guardar.']);
            }
            $parties = TenantParty::query()->where('tenant_id', $tenant->id)->whereIn('id', array_column($values['contributors'], 'tenant_party_id'))->orderBy('id')->lockForUpdate()->get(['id', 'display_name'])->keyBy('id');
            $roles = DB::table('contributor_roles')->where('context', 'work')->pluck('id', 'code');
            $attributes = array_intersect_key($values, array_flip(['title', 'alternate_titles', 'language', 'lyrics', 'iswc']));
            if ($work) {
                $work->fill([...$attributes, 'version' => $work->version + 1])->save();
            } else {
                $work = Work::create([...$attributes, 'tenant_id' => $tenant->id, 'created_by' => $actor->id, 'version' => 1]);
            }
            DB::table('work_contributors')->where('tenant_id', $tenant->id)->where('work_id', $work->id)->delete();
            $credits = [];
            foreach ($values['contributors'] as $position => $credit) {
                $party = $parties->get($credit['tenant_party_id']);
                abort_unless($party, 422);
                $name = trim($credit['credited_name'] ?? '') ?: $party->display_name;
                DB::table('work_contributors')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'work_id' => $work->id, 'tenant_party_id' => $party->id, 'contributor_role_id' => $roles[$credit['role_code']], 'credited_name' => $name, 'position' => $position + 1]);
                $credits[] = ['tenant_party_id' => $party->id, 'role_code' => $credit['role_code'], 'credited_name' => $name];
            }
            $snapshot = [...$work->only(['title', 'alternate_titles', 'language', 'lyrics', 'iswc', 'status']), 'contributors' => $credits];
            $revision = (string) Str::uuid();
            DB::table('work_revisions')->insert(['id' => $revision, 'tenant_id' => $tenant->id, 'work_id' => $work->id, 'version' => $work->version, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_by' => $actor->id, 'recorded_at' => now()]);
            $this->audit->execute($actor, $tenant, $id ? 'work.updated' : 'work.created', 'work', $work->id, ['version' => $work->version, 'revision_id' => $revision]);

            return $work->fresh();
        }, 3);
    }
}
