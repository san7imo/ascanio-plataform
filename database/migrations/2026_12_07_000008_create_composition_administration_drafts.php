<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CAPS = ['rights.composition_administration.view', 'rights.composition_administration.create', 'rights.composition_administration.update'];

    public function up(): void
    {
        Schema::create('composition_administrations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('work_id');
            $t->string('work_title');
            $t->uuid('source_ownership_id');
            $t->uuid('source_revision_id');
            $t->uuid('source_activation_id');
            $t->uuid('mandant_party_id');
            $t->string('mandant_name');
            $t->unsignedInteger('mandant_version');
            $t->decimal('source_percentage', 9, 6);
            $t->string('profile', 40)->default('composition_administration_general_v1');
            $t->string('status', 20)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $t->timestampsTz();
            $t->unique(['tenant_id', 'id']);
            $t->index(['tenant_id', 'work_id']);
            $t->foreign(['tenant_id', 'work_id'], 'admin_work_fk')->references(['tenant_id', 'id'])->on('works')->restrictOnDelete();
            $t->foreign(['tenant_id', 'source_ownership_id', 'source_revision_id'], 'admin_source_revision_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('composition_ownership_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'source_revision_id', 'mandant_party_id'], 'admin_source_interest_fk')->references(['tenant_id', 'revision_id', 'tenant_party_id'])->on('composition_ownership_holders')->restrictOnDelete();
            $t->foreign(['tenant_id', 'source_ownership_id', 'source_activation_id'], 'admin_source_activation_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('composition_ownership_activations')->restrictOnDelete();
        });
        Schema::create('composition_administration_revisions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('administration_id');
            $t->unsignedInteger('version');
            $t->uuid('administrator_party_id')->nullable();
            $t->string('administrator_name')->nullable();
            $t->unsignedInteger('administrator_version')->nullable();
            $t->decimal('percentage', 9, 6)->nullable();
            $t->jsonb('snapshot');
            $t->char('payload_sha256', 64);
            $t->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $t->timestampTz('recorded_at');
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'administration_id', 'version'], 'admin_revision_version');
            $t->foreign(['tenant_id', 'administration_id'], 'admin_revision_parent_fk')->references(['tenant_id', 'id'])->on('composition_administrations')->restrictOnDelete();
            $t->foreign(['tenant_id', 'administrator_party_id'], 'admin_revision_party_fk')->references(['tenant_id', 'id'])->on('tenant_parties')->restrictOnDelete();
        });
        foreach (['countries', 'evidence', 'requirements'] as $kind) {
            Schema::create('composition_administration_'.$kind, function (Blueprint $t) use ($kind) {
                $t->uuid('id')->primary();
                $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
                $t->uuid('revision_id');
                $t->unique(['tenant_id', 'id']);
                $t->foreign(['tenant_id', 'revision_id'], 'admin_'.$kind.'_revision_fk')->references(['tenant_id', 'id'])->on('composition_administration_revisions')->restrictOnDelete();
                if ($kind === 'countries') {
                    $t->char('country_code', 2);
                    $t->foreign('country_code')->references('code')->on('ownership_territory_codes')->restrictOnDelete();
                    $t->unique(['tenant_id', 'revision_id', 'country_code'], 'admin_country_unique');
                } else {
                    $t->uuid('document_version_id');
                    if ($kind === 'evidence') {
                        $t->foreign(['tenant_id', 'document_version_id'], 'admin_evidence_version_fk')->references(['tenant_id', 'id'])->on('document_versions')->restrictOnDelete();
                        $t->unique(['tenant_id', 'revision_id', 'document_version_id'], 'admin_evidence_unique');
                    } else {
                        $t->string('code', 20);
                        $t->string('description', 1000);
                        $t->foreign(['tenant_id', 'revision_id', 'document_version_id'], 'admin_requirement_source_fk')->references(['tenant_id', 'revision_id', 'document_version_id'])->on('composition_administration_evidence')->restrictOnDelete();
                        $t->unique(['tenant_id', 'revision_id', 'document_version_id', 'code'], 'admin_requirement_unique');
                    }
                }
            });
        }
        DB::statement("ALTER TABLE composition_administrations ADD CONSTRAINT admin_draft_valid CHECK (status='draft' AND profile='composition_administration_general_v1' AND version>0 AND mandant_version>0 AND source_percentage>0 AND source_percentage<=100 AND length(trim(work_title))>0 AND length(trim(mandant_name))>0)");
        DB::statement("ALTER TABLE composition_administration_revisions ADD CONSTRAINT admin_revision_valid CHECK (((percentage IS NULL OR (percentage>=0 AND percentage<=100)) AND version>0 AND payload_sha256 ~ '^[a-f0-9]{64}$' AND ((administrator_party_id IS NULL AND administrator_name IS NULL AND administrator_version IS NULL) OR (administrator_party_id IS NOT NULL AND length(trim(administrator_name))>0 AND administrator_version>0)) AND jsonb_typeof(snapshot)='object' AND jsonb_exists_all(snapshot, ARRAY['profile','base','base_percentage','work_id','work_title','source','administrator','percentage','territory_mode','country_codes','valid_from','end_mode','valid_until','source_note','evidence_version_ids','requirements']) AND snapshot->>'profile'='composition_administration_general_v1' AND snapshot->>'base'='ownership_interest' AND jsonb_typeof(snapshot->'country_codes')='array' AND jsonb_typeof(snapshot->'evidence_version_ids')='array' AND jsonb_typeof(snapshot->'requirements')='array' AND snapshot->>'territory_mode' IN ('unspecified','worldwide','countries') AND snapshot->>'end_mode' IN ('unspecified','date','open') AND (snapshot->>'percentage') IS NOT DISTINCT FROM percentage::text) IS TRUE)");
        DB::statement("ALTER TABLE composition_administration_requirements ADD CONSTRAINT admin_requirement_valid CHECK (code IN ('signature','representation','other') AND length(trim(description))>=5)");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_administration_history_mutation() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'Administration history is immutable' USING ERRCODE='23514'; END; $$;
            CREATE OR REPLACE FUNCTION protect_administration_source() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE s record;
            BEGIN
                IF TG_OP='UPDATE' THEN
                    IF (NEW.id,NEW.tenant_id,NEW.work_id,NEW.work_title,NEW.source_ownership_id,NEW.source_revision_id,NEW.source_activation_id,NEW.mandant_party_id,NEW.mandant_name,NEW.mandant_version,NEW.source_percentage,NEW.profile,NEW.created_by,NEW.created_at) IS DISTINCT FROM (OLD.id,OLD.tenant_id,OLD.work_id,OLD.work_title,OLD.source_ownership_id,OLD.source_revision_id,OLD.source_activation_id,OLD.mandant_party_id,OLD.mandant_name,OLD.mandant_version,OLD.source_percentage,OLD.profile,OLD.created_by,OLD.created_at) OR NEW.version<>OLD.version+1 THEN
                        RAISE EXCEPTION 'Administration source/provenance is immutable; drafts advance one version' USING ERRCODE='23514';
                    END IF;
                END IF;
                PERFORM id FROM composition_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.source_ownership_id FOR UPDATE;
                SELECT o.work_id,o.work_title,h.party_name,h.party_version,h.percentage INTO s FROM composition_ownerships o
                    JOIN composition_ownership_activations a ON a.tenant_id=o.tenant_id AND a.ownership_id=o.id AND a.id=o.activation_id
                    JOIN composition_ownership_revisions r ON r.tenant_id=o.tenant_id AND r.ownership_id=o.id AND r.id=a.revision_id AND r.version=o.version
                    JOIN composition_ownership_holders h ON h.tenant_id=r.tenant_id AND h.revision_id=r.id
                    WHERE o.tenant_id=NEW.tenant_id AND o.id=NEW.source_ownership_id AND o.status='active' AND o.profile='composition_general_v1' AND r.id=NEW.source_revision_id AND a.id=NEW.source_activation_id AND h.tenant_party_id=NEW.mandant_party_id AND h.percentage>0;
                IF NOT FOUND THEN RAISE EXCEPTION 'An exact positive activated ownership interest is required' USING ERRCODE='23514'; END IF;
                IF (NEW.work_id,NEW.work_title,NEW.mandant_name,NEW.mandant_version,NEW.source_percentage) IS DISTINCT FROM (s.work_id,s.work_title,s.party_name,s.party_version,s.percentage) THEN RAISE EXCEPTION 'Captured source identity mismatch' USING ERRCODE='23514'; END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER administration_source BEFORE INSERT OR UPDATE ON composition_administrations FOR EACH ROW EXECUTE FUNCTION protect_administration_source();
            CREATE OR REPLACE FUNCTION check_administration_revision_set() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE rid uuid; r record; p record; origin jsonb; expected_source jsonb; payload jsonb; actual jsonb;
            BEGIN
                IF TG_TABLE_NAME='composition_administration_revisions' THEN rid:=NEW.id; ELSE rid:=NEW.revision_id; END IF;
                SELECT * INTO STRICT r FROM composition_administration_revisions WHERE tenant_id=NEW.tenant_id AND id=rid;
                SELECT * INTO STRICT p FROM composition_administrations WHERE tenant_id=NEW.tenant_id AND id=r.administration_id;
                SELECT snapshot INTO STRICT origin FROM composition_ownership_revisions WHERE tenant_id=NEW.tenant_id AND id=p.source_revision_id AND ownership_id=p.source_ownership_id;
                payload:=r.snapshot;
                expected_source:=jsonb_build_object('ownership_id',p.source_ownership_id::text,'revision_id',p.source_revision_id::text,'activation_id',p.source_activation_id::text,'mandant_party_id',p.mandant_party_id::text,'mandant_name',p.mandant_name,'mandant_version',p.mandant_version,'percentage',p.source_percentage::text,'territory_mode',origin->'territory_mode','country_codes',origin->'country_codes','valid_from',origin->'valid_from','end_mode',origin->'end_mode','valid_until',origin->'valid_until');
                IF r.version>p.version OR payload->>'work_id' IS DISTINCT FROM p.work_id::text OR payload->>'work_title' IS DISTINCT FROM p.work_title OR payload->>'base_percentage' IS DISTINCT FROM p.source_percentage::text OR payload->'source' IS DISTINCT FROM expected_source THEN RAISE EXCEPTION 'Administration revision source mismatch' USING ERRCODE='23514'; END IF;
                actual:=CASE WHEN r.administrator_party_id IS NULL THEN 'null'::jsonb ELSE jsonb_build_object('tenant_party_id',r.administrator_party_id::text,'name',r.administrator_name,'party_version',r.administrator_version) END;
                IF payload->'administrator' IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Administrator snapshot mismatch' USING ERRCODE='23514'; END IF;
                SELECT COALESCE(jsonb_agg(country_code::text ORDER BY country_code),'[]'::jsonb) INTO actual FROM composition_administration_countries WHERE tenant_id=NEW.tenant_id AND revision_id=rid;
                IF payload->'country_codes' IS DISTINCT FROM actual OR ((payload->>'territory_mode'='countries') IS DISTINCT FROM (jsonb_array_length(actual)>0)) THEN RAISE EXCEPTION 'Exact administration territory set mismatch' USING ERRCODE='23514'; END IF;
                IF (payload->>'territory_mode'='worldwide' AND origin->>'territory_mode'<>'worldwide') OR (payload->>'territory_mode'='countries' AND origin->>'territory_mode'<>'worldwide' AND NOT (origin->'country_codes' @> actual)) THEN RAISE EXCEPTION 'Administration territory exceeds source' USING ERRCODE='23514'; END IF;
                IF ((payload->>'end_mode'='date') IS DISTINCT FROM (payload->>'valid_until' IS NOT NULL)) OR ((payload->>'valid_from')::date>(payload->>'valid_until')::date) OR ((payload->>'valid_from')::date<(origin->>'valid_from')::date) OR ((payload->>'valid_until')::date<(origin->>'valid_from')::date) OR (origin->>'valid_until' IS NOT NULL AND (payload->>'end_mode'='open' OR (payload->>'valid_from')::date>(origin->>'valid_until')::date OR (payload->>'valid_until')::date>(origin->>'valid_until')::date)) THEN RAISE EXCEPTION 'Administration interval exceeds source or is inconsistent' USING ERRCODE='23514'; END IF;
                SELECT COALESCE(jsonb_agg(document_version_id::text ORDER BY document_version_id),'[]'::jsonb) INTO actual FROM composition_administration_evidence WHERE tenant_id=NEW.tenant_id AND revision_id=rid;
                IF payload->'evidence_version_ids' IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Exact administration evidence set mismatch' USING ERRCODE='23514'; END IF;
                SELECT COALESCE(jsonb_agg(jsonb_build_object('document_version_id',document_version_id::text,'code',code,'description',description) ORDER BY document_version_id,code),'[]'::jsonb) INTO actual FROM composition_administration_requirements WHERE tenant_id=NEW.tenant_id AND revision_id=rid;
                IF payload->'requirements' IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Exact administration requirement set mismatch' USING ERRCODE='23514'; END IF;
                RETURN NULL;
            END; $$;
            CREATE OR REPLACE FUNCTION check_administration_current_revision() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM composition_administrations p JOIN composition_administration_revisions r ON r.tenant_id=p.tenant_id AND r.administration_id=p.id AND r.version=p.version WHERE p.tenant_id=NEW.tenant_id AND p.id=NEW.id) THEN RAISE EXCEPTION 'Administration requires its current immutable revision' USING ERRCODE='23514'; END IF;
                RETURN NULL;
            END; $$;
            CREATE CONSTRAINT TRIGGER administration_current_revision AFTER INSERT OR UPDATE ON composition_administrations DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_administration_current_revision();
            SQL);
        foreach (['revisions', 'countries', 'evidence', 'requirements'] as $kind) {
            $table = 'composition_administration_'.$kind;
            DB::statement("CREATE TRIGGER {$table}_immutable BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION reject_administration_history_mutation()");
            DB::statement("CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION reject_administration_history_mutation()");
            DB::statement("CREATE CONSTRAINT TRIGGER {$table}_complete AFTER INSERT ON {$table} DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_administration_revision_set()");
        }
        foreach (self::CAPS as $code) {
            DB::table('permissions')->insertOrIgnore(['id' => (string) Str::uuid(), 'code' => $code]);
        }
        $permissions = DB::table('permissions')->whereIn('code', self::CAPS)->pluck('id');
        DB::table('roles')->where('system_kind', 'owner')->orderBy('id')->each(function ($role) use ($permissions) {
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $permission, 'is_delegable' => true]);
            }
            DB::table('audit_events')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $role->tenant_id, 'actor_type' => 'migration', 'actor_id' => null, 'action' => 'access.composition_administration.upgraded', 'resource_type' => 'role', 'resource_id' => $role->id, 'occurred_at' => now(), 'changes' => json_encode(['source' => '2026_12_07_000008', 'capabilities' => self::CAPS], JSON_THROW_ON_ERROR)]);
        });
    }

    public function down(): void
    {
        $permissions = DB::table('permissions')->whereIn('code', self::CAPS)->pluck('id');
        if (DB::table('composition_administrations')->exists() || DB::table('audit_events')->where('action', 'access.composition_administration.upgraded')->exists()
            || DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->whereIn('permission_id', $permissions)->whereNull('roles.system_kind')->exists()
            || collect(self::CAPS)->contains(fn ($code) => DB::table('team_invitation_roles')->whereJsonContains('snapshot->permissions', [['code' => $code]])->exists())) {
            throw new RuntimeException('Administration history must be preserved; use a forward migration.');
        }
        foreach (['requirements', 'evidence', 'countries', 'revisions'] as $kind) {
            Schema::drop('composition_administration_'.$kind);
        }
        Schema::drop('composition_administrations');
        foreach (['reject_administration_history_mutation', 'protect_administration_source', 'check_administration_revision_set', 'check_administration_current_revision'] as $function) {
            DB::statement("DROP FUNCTION {$function}()");
        }
        DB::table('role_permissions')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
    }
};
