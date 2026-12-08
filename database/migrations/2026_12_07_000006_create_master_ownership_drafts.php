<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CAPABILITIES = ['rights.master.view', 'rights.master.create', 'rights.master.update'];

    public function up(): void
    {
        Schema::create('master_ownerships', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('recording_id');
            $t->string('recording_title');
            $t->unsignedInteger('recording_version');
            $t->foreign(['tenant_id', 'recording_id', 'recording_version'], 'master_ownership_recording_revision_fk')->references(['tenant_id', 'recording_id', 'version'])->on('recording_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'recording_id'])->references(['tenant_id', 'id'])->on('recordings')->restrictOnDelete();
            $t->string('profile', 40)->default('master_general_v1');
            $t->string('status', 20)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $t->timestampsTz();
            $t->unique(['tenant_id', 'id']);
            $t->index(['tenant_id', 'recording_id']);
        });
        Schema::create('master_ownership_revisions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('ownership_id');
            $t->unsignedInteger('version');
            $t->jsonb('snapshot');
            $t->char('payload_sha256', 64);
            $t->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $t->timestampTz('recorded_at');
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'ownership_id', 'version'], 'master_ownership_revision_version');
            $t->foreign(['tenant_id', 'ownership_id'])->references(['tenant_id', 'id'])->on('master_ownerships')->restrictOnDelete();
        });
        foreach (['holders', 'countries', 'evidence', 'requirements'] as $kind) {
            Schema::create('master_ownership_'.$kind, function (Blueprint $t) use ($kind) {
                $t->uuid('id')->primary();
                $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
                $t->uuid('revision_id');
                $t->unique(['tenant_id', 'id']);
                $t->foreign(['tenant_id', 'revision_id'])->references(['tenant_id', 'id'])->on('master_ownership_revisions')->restrictOnDelete();
                if ($kind === 'holders') {
                    $t->uuid('tenant_party_id');
                    $t->string('party_name');
                    $t->unsignedInteger('party_version');
                    $t->decimal('percentage', 9, 6)->nullable();
                    $t->foreign(['tenant_id', 'tenant_party_id'])->references(['tenant_id', 'id'])->on('tenant_parties')->restrictOnDelete();
                    $t->unique(['tenant_id', 'revision_id', 'tenant_party_id'], 'master_ownership_holder_unique');
                } elseif ($kind === 'countries') {
                    $t->char('country_code', 2);
                    $t->foreign('country_code')->references('code')->on('ownership_territory_codes')->restrictOnDelete();
                    $t->unique(['tenant_id', 'revision_id', 'country_code'], 'master_ownership_country_unique');
                } elseif ($kind === 'requirements') {
                    $t->uuid('document_version_id');
                    $t->string('code', 20);
                    $t->string('description', 1000);
                    $t->foreign(['tenant_id', 'revision_id', 'document_version_id'], 'master_ownership_requirement_source_fk')->references(['tenant_id', 'revision_id', 'document_version_id'])->on('master_ownership_evidence')->restrictOnDelete();
                    $t->unique(['tenant_id', 'revision_id', 'document_version_id', 'code'], 'master_ownership_requirement_unique');
                } else {
                    $t->uuid('document_version_id');
                    $t->foreign(['tenant_id', 'document_version_id'])->references(['tenant_id', 'id'])->on('document_versions')->restrictOnDelete();
                    $t->unique(['tenant_id', 'revision_id', 'document_version_id'], 'master_ownership_evidence_unique');
                }
            });
        }
        DB::statement("ALTER TABLE master_ownerships ADD CONSTRAINT master_ownership_draft_valid CHECK (status='draft' AND profile='master_general_v1' AND version>0 AND recording_version>0 AND length(trim(recording_title))>0)");
        DB::statement('ALTER TABLE master_ownership_holders ADD CONSTRAINT master_ownership_percentage_valid CHECK ((percentage IS NULL OR (percentage>=0 AND percentage<=100)) AND party_version>0 AND length(trim(party_name))>0)');
        DB::statement("ALTER TABLE master_ownership_revisions ADD CONSTRAINT master_ownership_snapshot_valid CHECK ((jsonb_exists_all(snapshot, ARRAY['profile','base','base_percentage','recording_id','recording_title','recording_version','requirements','holders','country_codes','evidence_version_ids','territory_mode','valid_from','end_mode','valid_until','source_note']) AND snapshot->>'territory_mode' IN ('unspecified','worldwide','countries') AND snapshot->>'end_mode' IN ('unspecified','date','open') AND version>0 AND payload_sha256 ~ '^[a-f0-9]{64}$' AND jsonb_typeof(snapshot)='object' AND snapshot->>'profile'='master_general_v1' AND snapshot->>'base'='whole_master' AND snapshot->>'base_percentage'='100.000000' AND jsonb_typeof(snapshot->'requirements')='array' AND jsonb_typeof(snapshot->'holders')='array' AND jsonb_typeof(snapshot->'country_codes')='array' AND jsonb_typeof(snapshot->'evidence_version_ids')='array' AND snapshot->>'territory_mode' IS NOT NULL AND snapshot->>'end_mode' IS NOT NULL) IS TRUE)");
        DB::statement("ALTER TABLE master_ownership_requirements ADD CONSTRAINT master_ownership_requirement_valid CHECK (code IN ('signature','representation','other') AND length(trim(description))>=5)");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_master_ownership_history_mutation() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'Ownership history is immutable' USING ERRCODE='23514'; END; $$;
            CREATE OR REPLACE FUNCTION protect_master_ownership_identity() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF (NEW.id,NEW.tenant_id,NEW.recording_id,NEW.recording_title,NEW.recording_version,NEW.profile,NEW.created_by,NEW.created_at) IS DISTINCT FROM (OLD.id,OLD.tenant_id,OLD.recording_id,OLD.recording_title,OLD.recording_version,OLD.profile,OLD.created_by,OLD.created_at) THEN
                    RAISE EXCEPTION 'Ownership resource and provenance cannot change' USING ERRCODE='23514';
                END IF;
                IF NEW.version<>OLD.version+1 THEN RAISE EXCEPTION 'A draft update must advance one revision' USING ERRCODE='23514'; END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER master_ownership_identity BEFORE UPDATE ON master_ownerships FOR EACH ROW EXECUTE FUNCTION protect_master_ownership_identity();
            CREATE OR REPLACE FUNCTION check_master_ownership_revision_set() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE rid uuid; payload jsonb; actual jsonb; parent_record record; rev record;
            BEGIN
                IF TG_TABLE_NAME='master_ownership_revisions' THEN rid:=NEW.id; ELSE rid:=NEW.revision_id; END IF;
                SELECT * INTO STRICT rev FROM master_ownership_revisions WHERE tenant_id=NEW.tenant_id AND id=rid;
                payload:=rev.snapshot;
                SELECT * INTO STRICT parent_record FROM master_ownerships WHERE tenant_id=NEW.tenant_id AND id=rev.ownership_id;
                IF rev.version>parent_record.version OR payload->>'recording_id' IS DISTINCT FROM parent_record.recording_id::text OR payload->>'recording_title' IS DISTINCT FROM parent_record.recording_title OR payload->>'recording_version' IS DISTINCT FROM parent_record.recording_version::text THEN
                    RAISE EXCEPTION 'Ownership revision identity mismatch' USING ERRCODE='23514';
                END IF;
                SELECT COALESCE(jsonb_agg(jsonb_build_object('tenant_party_id',tenant_party_id::text,'party_name',party_name,'party_version',party_version,'percentage',percentage::text) ORDER BY tenant_party_id),'[]'::jsonb) INTO actual FROM master_ownership_holders WHERE tenant_id=NEW.tenant_id AND revision_id=rid;
                IF payload->'holders' IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Exact holder set mismatch' USING ERRCODE='23514'; END IF;
                SELECT COALESCE(jsonb_agg(country_code::text ORDER BY country_code),'[]'::jsonb) INTO actual FROM master_ownership_countries WHERE tenant_id=NEW.tenant_id AND revision_id=rid;
                IF payload->'country_codes' IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Exact territory set mismatch' USING ERRCODE='23514'; END IF;
                IF (payload->>'territory_mode'='countries' AND jsonb_array_length(actual)=0) OR (payload->>'territory_mode' IN ('unspecified','worldwide') AND actual<>'[]'::jsonb) OR payload->>'territory_mode' NOT IN ('unspecified','worldwide','countries') THEN RAISE EXCEPTION 'Invalid territory scope' USING ERRCODE='23514'; END IF;
                SELECT COALESCE(jsonb_agg(document_version_id::text ORDER BY document_version_id),'[]'::jsonb) INTO actual FROM master_ownership_evidence WHERE tenant_id=NEW.tenant_id AND revision_id=rid;
                IF payload->'evidence_version_ids' IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Exact evidence set mismatch' USING ERRCODE='23514'; END IF;
                SELECT COALESCE(jsonb_agg(jsonb_build_object('document_version_id',document_version_id::text,'code',code,'description',description) ORDER BY document_version_id,code),'[]'::jsonb) INTO actual FROM master_ownership_requirements WHERE tenant_id=NEW.tenant_id AND revision_id=rid;
                IF payload->'requirements' IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Exact requirement set mismatch' USING ERRCODE='23514'; END IF;
                IF payload->>'end_mode' NOT IN ('unspecified','date','open') OR ((payload->>'end_mode'='date') IS DISTINCT FROM (payload->>'valid_until' IS NOT NULL)) OR ((payload->>'valid_from')::date>(payload->>'valid_until')::date) THEN RAISE EXCEPTION 'Invalid ownership interval' USING ERRCODE='23514'; END IF;
                RETURN NULL;
            END; $$;
            CREATE OR REPLACE FUNCTION check_master_ownership_current_revision() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM master_ownerships o JOIN master_ownership_revisions r ON (r.tenant_id,r.ownership_id,r.version)=(o.tenant_id,o.id,o.version) WHERE o.tenant_id=NEW.tenant_id AND o.id=NEW.id) THEN
                    RAISE EXCEPTION 'Ownership requires its current immutable revision' USING ERRCODE='23514';
                END IF; RETURN NULL;
            END; $$;
            CREATE CONSTRAINT TRIGGER master_ownership_current_revision AFTER INSERT OR UPDATE ON master_ownerships DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_master_ownership_current_revision();
            SQL);
        foreach (['revisions', 'holders', 'countries', 'evidence', 'requirements'] as $kind) {
            $table = 'master_ownership_'.$kind;
            DB::statement("CREATE TRIGGER {$table}_immutable BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION reject_master_ownership_history_mutation()");
            DB::statement("CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION reject_master_ownership_history_mutation()");
            DB::statement("CREATE CONSTRAINT TRIGGER {$table}_complete AFTER INSERT ON {$table} DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_master_ownership_revision_set()");
        }
        foreach (self::CAPABILITIES as $code) {
            DB::table('permissions')->insertOrIgnore(['id' => (string) Str::uuid(), 'code' => $code]);
        }
        $permissions = DB::table('permissions')->whereIn('code', self::CAPABILITIES)->pluck('id');
        DB::table('roles')->where('system_kind', 'owner')->orderBy('id')->each(function ($role) use ($permissions) {
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $permission, 'is_delegable' => true]);
            }
            DB::table('audit_events')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $role->tenant_id, 'actor_type' => 'migration', 'actor_id' => null, 'action' => 'access.master_ownership.upgraded', 'resource_type' => 'role', 'resource_id' => $role->id, 'occurred_at' => now(), 'changes' => json_encode(['source' => '2026_12_07_000006', 'capabilities' => self::CAPABILITIES], JSON_THROW_ON_ERROR)]);
        });
    }

    public function down(): void
    {
        $permissions = DB::table('permissions')->whereIn('code', self::CAPABILITIES)->pluck('id');
        if (DB::table('master_ownerships')->exists() || DB::table('audit_events')->where('action', 'access.master_ownership.upgraded')->exists()
            || DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->whereIn('permission_id', $permissions)->whereNull('roles.system_kind')->exists()
            || collect(self::CAPABILITIES)->contains(fn ($code) => DB::table('team_invitation_roles')->whereJsonContains('snapshot->permissions', [['code' => $code]])->exists())) {
            throw new RuntimeException('Ownership history must be preserved; use a forward migration.');
        }
        foreach (['requirements', 'evidence', 'countries', 'holders', 'revisions'] as $kind) {
            Schema::drop('master_ownership_'.$kind);
        }
        Schema::drop('master_ownerships');
        foreach (['reject_master_ownership_history_mutation', 'protect_master_ownership_identity', 'check_master_ownership_revision_set', 'check_master_ownership_current_revision'] as $function) {
            DB::statement("DROP FUNCTION {$function}()");
        }
        DB::table('role_permissions')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
    }
};
