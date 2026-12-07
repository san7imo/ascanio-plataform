<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CAPABILITIES = ['parties.relationship.view', 'parties.relationship.create', 'parties.relationship.update', 'parties.affiliation.view', 'parties.affiliation.create', 'parties.affiliation.update'];

    public function up(): void
    {
        foreach (['relationship', 'affiliation'] as $kind) {
            $parent = 'party_'.$kind.'s';
            $revision = 'party_'.$kind.'_revisions';
            $evidence = 'party_'.$kind.'_evidence';
            Schema::create($parent, function (Blueprint $t) use ($kind) {
                $t->uuid('id')->primary();
                $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
                if ($kind === 'relationship') {
                    foreach (['representative_id', 'represented_id'] as $fk) {
                        $t->uuid($fk);
                        $t->foreign(['tenant_id', $fk])->references(['tenant_id', 'id'])->on('tenant_parties')->restrictOnDelete();
                    }
                    $t->string('representative_name');
                    $t->string('represented_name');
                    $t->string('relationship_type', 30);
                    $t->text('authority')->nullable();
                    $t->string('scope_kind', 30);
                    $t->string('scope_label')->nullable();
                    foreach (['work_id' => 'works', 'recording_id' => 'recordings', 'artist_profile_id' => 'artist_profiles', 'release_id' => 'releases'] as $fk => $table) {
                        $t->uuid($fk)->nullable();
                        $t->foreign(['tenant_id', $fk])->references(['tenant_id', 'id'])->on($table)->restrictOnDelete();
                    }
                } else {
                    foreach (['tenant_party_id', 'organization_id'] as $fk) {
                        $t->uuid($fk);
                        $t->foreign(['tenant_id', $fk])->references(['tenant_id', 'id'])->on('tenant_parties')->restrictOnDelete();
                    }
                    $t->string('party_name');
                    $t->string('organization_name');
                    $t->string('affiliation_type', 30);
                    $t->string('membership_reference', 100)->nullable();
                    $t->text('rights_scope')->nullable();
                }
                $t->date('valid_from')->nullable();
                $t->date('valid_until')->nullable();
                $t->text('territory')->nullable();
                $t->text('source_note')->nullable();
                $t->string('status', 20)->default('draft');
                $t->unsignedInteger('version')->default(1);
                $t->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
                $t->timestampsTz();
                $t->unique(['tenant_id', 'id']);
                $t->index(['tenant_id', $kind === 'relationship' ? 'represented_name' : 'party_name']);
            });
            Schema::create($revision, function (Blueprint $t) use ($kind, $parent) {
                $t->uuid('id')->primary();
                $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
                $t->uuid($kind.'_id');
                $t->unsignedInteger('version');
                $t->jsonb('snapshot');
                $t->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
                $t->timestampTz('recorded_at');
                $t->foreign(['tenant_id', $kind.'_id'])->references(['tenant_id', 'id'])->on($parent)->restrictOnDelete();
                $t->unique(['tenant_id', 'id']);
                $t->unique(['tenant_id', $kind.'_id', 'version'], 'party_'.$kind.'_revision_version');
            });
            Schema::create($evidence, function (Blueprint $t) use ($revision) {
                $t->uuid('id')->primary();
                $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
                $t->uuid('revision_id');
                $t->uuid('document_version_id');
                $t->foreign(['tenant_id', 'revision_id'])->references(['tenant_id', 'id'])->on($revision)->restrictOnDelete();
                $t->foreign(['tenant_id', 'document_version_id'])->references(['tenant_id', 'id'])->on('document_versions')->restrictOnDelete();
                $t->unique(['tenant_id', 'revision_id', 'document_version_id'], 'party_'.$revision.'_evidence_unique');
            });
            DB::statement("ALTER TABLE {$parent} ADD CONSTRAINT party_{$kind}_valid CHECK (status='draft' AND version>0 AND (valid_from IS NULL OR valid_until IS NULL OR valid_until>=valid_from))");
            DB::statement("ALTER TABLE {$revision} ADD CONSTRAINT party_{$kind}_revision_valid CHECK (version>0)");
        }
        DB::statement("ALTER TABLE party_relationships ADD CONSTRAINT relationship_endpoints CHECK (representative_id<>represented_id AND relationship_type IN ('management','representation','agency','other') AND length(trim(representative_name))>0 AND length(trim(represented_name))>0)");
        DB::statement("ALTER TABLE party_relationships ADD CONSTRAINT relationship_scope CHECK ((scope_kind='party' AND num_nonnulls(work_id,recording_id,artist_profile_id,release_id)=0 AND scope_label IS NULL) OR (num_nonnulls(work_id,recording_id,artist_profile_id,release_id)=1 AND scope_label IS NOT NULL AND length(trim(scope_label))>0 AND ((scope_kind='work' AND work_id IS NOT NULL) OR (scope_kind='recording' AND recording_id IS NOT NULL) OR (scope_kind='artist_profile' AND artist_profile_id IS NOT NULL) OR (scope_kind='release' AND release_id IS NOT NULL))))");
        DB::statement("ALTER TABLE party_affiliations ADD CONSTRAINT affiliation_endpoints CHECK (tenant_party_id<>organization_id AND affiliation_type IN ('collecting_society','publisher','professional_association','other') AND length(trim(party_name))>0 AND length(trim(organization_name))>0)");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_party_connection_history_mutation() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'Party connection history is immutable' USING ERRCODE='23514'; END; $$;
            SQL);
        foreach (['party_relationship_revisions', 'party_affiliation_revisions', 'party_relationship_evidence', 'party_affiliation_evidence'] as $table) {
            DB::statement("CREATE TRIGGER {$table}_immutable BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION reject_party_connection_history_mutation()");
            DB::statement("CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION reject_party_connection_history_mutation()");
        }
        foreach (['relationship', 'affiliation'] as $kind) {
            $revisions = 'party_'.$kind.'_revisions';
            $links = 'party_'.$kind.'_evidence';
            DB::unprepared(<<<SQL
                CREATE OR REPLACE FUNCTION check_{$kind}_evidence_set() RETURNS trigger LANGUAGE plpgsql AS \$\$
                DECLARE connection_revision uuid; expected jsonb; actual jsonb;
                BEGIN
                    IF TG_TABLE_NAME = '{$revisions}' THEN connection_revision := NEW.id;
                    ELSE connection_revision := NEW.revision_id; END IF;
                    SELECT snapshot->'evidence_version_ids' INTO expected FROM {$revisions} WHERE tenant_id=NEW.tenant_id AND id=connection_revision;
                    SELECT COALESCE(jsonb_agg(document_version_id::text ORDER BY document_version_id::text),'[]'::jsonb) INTO actual FROM {$links} WHERE tenant_id=NEW.tenant_id AND revision_id=connection_revision;
                    IF expected IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Exact evidence set must match its immutable revision' USING ERRCODE='23514'; END IF;
                    RETURN NULL;
                END; \$\$;
                CREATE CONSTRAINT TRIGGER {$kind}_evidence_complete_on_revisions AFTER INSERT ON {$revisions} DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_{$kind}_evidence_set();
                CREATE CONSTRAINT TRIGGER {$kind}_evidence_complete_on_links AFTER INSERT ON {$links} DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_{$kind}_evidence_set();
                SQL);
        }
        foreach (self::CAPABILITIES as $code) {
            DB::table('permissions')->insertOrIgnore(['id' => (string) Str::uuid(), 'code' => $code]);
        }
        $permissions = DB::table('permissions')->whereIn('code', self::CAPABILITIES)->pluck('id');
        // Bounded owner bundle upgrade. Pause writers/workers; retain existing grant epochs.
        DB::table('roles')->where('system_kind', 'owner')->orderBy('id')->each(function ($role) use ($permissions) {
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $permission, 'is_delegable' => true]);
            }
            DB::table('audit_events')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $role->tenant_id, 'actor_type' => 'migration', 'actor_id' => null, 'action' => 'access.party_connections.upgraded', 'resource_type' => 'role', 'resource_id' => $role->id, 'occurred_at' => now(), 'changes' => json_encode(['source' => '2026_12_07_000003', 'capabilities' => self::CAPABILITIES], JSON_THROW_ON_ERROR)]);
        });
    }

    public function down(): void
    {
        $permissions = DB::table('permissions')->whereIn('code', self::CAPABILITIES)->pluck('id');
        if (DB::table('party_relationships')->exists() || DB::table('party_affiliations')->exists() || DB::table('audit_events')->where('action', 'access.party_connections.upgraded')->exists()
            || DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->whereIn('permission_id', $permissions)->whereNull('roles.system_kind')->exists()
            || collect(self::CAPABILITIES)->contains(fn ($code) => DB::table('team_invitation_roles')->whereJsonContains('snapshot->permissions', [['code' => $code]])->exists())) {
            throw new RuntimeException('Party connection history must be preserved; use a forward migration.');
        }
        foreach (['party_relationship_evidence', 'party_affiliation_evidence', 'party_relationship_revisions', 'party_affiliation_revisions', 'party_relationships', 'party_affiliations'] as $table) {
            Schema::drop($table);
        }
        DB::statement('DROP FUNCTION reject_party_connection_history_mutation()');
        DB::statement('DROP FUNCTION check_relationship_evidence_set()');
        DB::statement('DROP FUNCTION check_affiliation_evidence_set()');
        DB::table('role_permissions')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
    }
};
