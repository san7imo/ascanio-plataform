<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CAPS = ['rights.master.confirm', 'rights.master.activate'];

    public function up(): void
    {
        Schema::table('master_ownership_revisions', fn (Blueprint $t) => $t->unique(['tenant_id', 'ownership_id', 'id'], 'master_ownership_revision_identity'));
        Schema::table('master_ownerships', function (Blueprint $t) {
            foreach (['source_ownership_id', 'source_revision_id', 'confirmed_review_id', 'activation_id'] as $field) {
                $t->uuid($field)->nullable();
            }
            $t->foreign(['tenant_id', 'source_ownership_id', 'source_revision_id'], 'master_ownership_source_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('master_ownership_revisions')->restrictOnDelete();
        });
        Schema::create('master_ownership_reviews', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('ownership_id');
            $t->uuid('revision_id');
            $t->char('payload_sha256', 64);
            $t->string('decision', 20);
            $t->jsonb('conditions');
            $t->text('justification');
            $t->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $t->uuid('request_key');
            $t->char('request_hash', 64);
            $t->timestampTz('recorded_at');
            $t->foreign(['tenant_id', 'ownership_id', 'revision_id'], 'master_ownership_review_revision_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('master_ownership_revisions')->restrictOnDelete();
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'ownership_id', 'id'], 'master_ownership_review_identity');
            $t->unique(['tenant_id', 'actor_id', 'request_key'], 'master_ownership_review_request_unique');
        });
        Schema::create('master_ownership_activations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('ownership_id');
            $t->uuid('revision_id');
            $t->uuid('review_id');
            $t->char('payload_sha256', 64);
            $t->date('valid_from');
            $t->date('valid_until')->nullable();
            $t->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $t->uuid('request_key');
            $t->char('request_hash', 64);
            $t->timestampTz('recorded_at');
            $t->foreign(['tenant_id', 'ownership_id', 'revision_id'], 'master_ownership_activation_revision_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('master_ownership_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'ownership_id', 'review_id'], 'master_ownership_activation_review_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('master_ownership_reviews')->restrictOnDelete();
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'ownership_id', 'id'], 'master_ownership_activation_identity');
            $t->unique(['tenant_id', 'ownership_id']);
            $t->unique(['tenant_id', 'actor_id', 'request_key'], 'master_ownership_activation_request_unique');
        });
        Schema::table('master_ownerships', function (Blueprint $t) {
            $t->foreign(['tenant_id', 'id', 'confirmed_review_id'], 'master_ownership_confirmation_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('master_ownership_reviews')->restrictOnDelete();
            $t->foreign(['tenant_id', 'id', 'activation_id'], 'master_ownership_activation_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('master_ownership_activations')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE master_ownerships DROP CONSTRAINT master_ownership_draft_valid');
        DB::statement("ALTER TABLE master_ownerships ADD CONSTRAINT master_ownership_draft_valid CHECK (status IN ('draft','confirmed','active') AND profile='master_general_v1' AND version>0 AND recording_version>0 AND length(trim(recording_title))>0 AND ((source_ownership_id IS NULL)=(source_revision_id IS NULL)) AND (source_ownership_id IS NULL OR source_ownership_id<>id) AND ((status='draft' AND confirmed_review_id IS NULL AND activation_id IS NULL) OR (status='confirmed' AND confirmed_review_id IS NOT NULL AND activation_id IS NULL) OR (status='active' AND confirmed_review_id IS NOT NULL AND activation_id IS NOT NULL)))");
        DB::statement("ALTER TABLE master_ownership_reviews ADD CONSTRAINT master_ownership_review_valid CHECK (decision IN ('observed','confirmed') AND jsonb_typeof(conditions)='array' AND length(trim(justification))>=10 AND payload_sha256 ~ '^[a-f0-9]{64}$' AND request_hash ~ '^[a-f0-9]{64}$')");
        DB::statement('CREATE UNIQUE INDEX master_ownership_one_confirmation ON master_ownership_reviews (tenant_id,ownership_id) WHERE decision=\'confirmed\'');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_master_ownership_identity() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF (NEW.id,NEW.tenant_id,NEW.recording_id,NEW.recording_title,NEW.recording_version,NEW.profile,NEW.created_by,NEW.created_at) IS DISTINCT FROM (OLD.id,OLD.tenant_id,OLD.recording_id,OLD.recording_title,OLD.recording_version,OLD.profile,OLD.created_by,OLD.created_at) THEN
                    RAISE EXCEPTION 'Ownership resource and provenance cannot change' USING ERRCODE='23514';
                END IF;
                IF NEW.version<>OLD.version AND (OLD.status<>'draft' OR NEW.status<>'draft' OR NEW.version<>OLD.version+1) THEN RAISE EXCEPTION 'Only draft edits may advance one revision' USING ERRCODE='23514'; END IF;
                RETURN NEW;
            END; $$;
            CREATE OR REPLACE FUNCTION protect_master_ownership_workflow() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE source_record record;
            BEGIN
                IF TG_OP='UPDATE' THEN
                    IF (NEW.source_ownership_id,NEW.source_revision_id,NEW.created_at) IS DISTINCT FROM (OLD.source_ownership_id,OLD.source_revision_id,OLD.created_at)
                        OR (OLD.status<>'draft' AND NEW.version<>OLD.version)
                        OR (NEW.status<>OLD.status AND NOT ((OLD.status='draft' AND NEW.status='confirmed') OR (OLD.status='confirmed' AND NEW.status='active')))
                        OR (OLD.confirmed_review_id IS NOT NULL AND NEW.confirmed_review_id IS DISTINCT FROM OLD.confirmed_review_id)
                        OR (OLD.activation_id IS NOT NULL AND NEW.activation_id IS DISTINCT FROM OLD.activation_id) THEN
                        RAISE EXCEPTION 'Frozen ownership content and workflow cannot be rewritten' USING ERRCODE='23514';
                    END IF;
                ELSE
                    IF NEW.status<>'draft' THEN RAISE EXCEPTION 'Ownership starts as draft' USING ERRCODE='23514'; END IF;
                    IF NEW.source_ownership_id IS NOT NULL THEN
                        SELECT * INTO source_record FROM master_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.source_ownership_id;
                        IF NOT FOUND OR source_record.status='draft' OR source_record.recording_id<>NEW.recording_id OR source_record.profile<>NEW.profile OR NOT EXISTS (SELECT 1 FROM master_ownership_revisions WHERE tenant_id=NEW.tenant_id AND ownership_id=source_record.id AND id=NEW.source_revision_id AND version=source_record.version) THEN RAISE EXCEPTION 'Invalid ownership correction source' USING ERRCODE='23514'; END IF;
                    END IF;
                END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER master_ownership_workflow BEFORE INSERT OR UPDATE ON master_ownerships FOR EACH ROW EXECUTE FUNCTION protect_master_ownership_workflow();
            CREATE OR REPLACE FUNCTION master_ownership_revision_requires_draft() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE owner_record record;
            BEGIN
                SELECT * INTO STRICT owner_record FROM master_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.ownership_id FOR UPDATE;
                IF owner_record.status<>'draft' THEN RAISE EXCEPTION 'Cannot add revisions to frozen ownership' USING ERRCODE='23514'; END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER master_ownership_revision_draft BEFORE INSERT ON master_ownership_revisions FOR EACH ROW EXECUTE FUNCTION master_ownership_revision_requires_draft();
            CREATE OR REPLACE FUNCTION validate_master_ownership_review() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE o record; r record; expected jsonb; actual jsonb; item jsonb;
            BEGIN
                SELECT * INTO STRICT o FROM master_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.ownership_id FOR UPDATE;
                SELECT * INTO STRICT r FROM master_ownership_revisions WHERE tenant_id=NEW.tenant_id AND ownership_id=o.id AND id=NEW.revision_id;
                IF o.status<>'draft' OR r.version<>o.version OR r.payload_sha256<>NEW.payload_sha256 OR EXISTS (SELECT 1 FROM master_ownership_revisions WHERE tenant_id=NEW.tenant_id AND ownership_id=o.id AND recorded_by=NEW.actor_id) THEN RAISE EXCEPTION 'Review must target current draft and a distinct preparer' USING ERRCODE='23514'; END IF;
                SELECT COALESCE(jsonb_agg(document_version_id::text||':'||code ORDER BY document_version_id::text||':'||code),'[]'::jsonb) INTO expected FROM master_ownership_evidence CROSS JOIN (VALUES ('signature'),('representation'),('other')) AS codes(code) WHERE tenant_id=NEW.tenant_id AND revision_id=r.id;
                SELECT COALESCE(jsonb_agg(value->>'document_version_id'||':'||(value->>'code') ORDER BY value->>'document_version_id'||':'||(value->>'code')),'[]'::jsonb) INTO actual FROM jsonb_array_elements(NEW.conditions);
                IF expected IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Review conditions must cover exact sources' USING ERRCODE='23514'; END IF;
                FOR item IN SELECT value FROM jsonb_array_elements(NEW.conditions) LOOP
                    IF (item->>'decision' IN ('pending','satisfied','not_applicable') AND length(trim(item->>'justification'))>=5) IS NOT TRUE THEN RAISE EXCEPTION 'Explicit condition decision required' USING ERRCODE='23514'; END IF;
                    IF item->>'decision'='not_applicable' AND EXISTS (SELECT 1 FROM master_ownership_requirements WHERE tenant_id=NEW.tenant_id AND revision_id=r.id AND document_version_id::text=item->>'document_version_id' AND code=item->>'code') THEN RAISE EXCEPTION 'Required source condition cannot be waived' USING ERRCODE='23514'; END IF;
                END LOOP;
                IF NEW.decision='confirmed' THEN
                    IF expected='[]'::jsonb OR EXISTS (SELECT 1 FROM jsonb_array_elements(NEW.conditions) WHERE value->>'decision'='pending') OR NOT EXISTS (SELECT 1 FROM master_ownership_holders WHERE tenant_id=NEW.tenant_id AND revision_id=r.id) OR EXISTS (SELECT 1 FROM master_ownership_holders WHERE tenant_id=NEW.tenant_id AND revision_id=r.id AND percentage IS NULL) OR (SELECT SUM(percentage) FROM master_ownership_holders WHERE tenant_id=NEW.tenant_id AND revision_id=r.id)<>100 OR r.snapshot->>'territory_mode'='unspecified' OR r.snapshot->>'valid_from' IS NULL OR r.snapshot->>'end_mode'='unspecified' THEN RAISE EXCEPTION 'Incomplete ownership cannot be confirmed' USING ERRCODE='23514'; END IF;
                END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER master_ownership_review_validated BEFORE INSERT ON master_ownership_reviews FOR EACH ROW EXECUTE FUNCTION validate_master_ownership_review();
            CREATE OR REPLACE FUNCTION validate_master_ownership_activation() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE o record; r record; review_record record; today date;
            BEGIN
                SELECT * INTO STRICT o FROM master_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.ownership_id FOR UPDATE;
                PERFORM id FROM recordings WHERE tenant_id=NEW.tenant_id AND id=o.recording_id FOR UPDATE;
                SELECT * INTO STRICT r FROM master_ownership_revisions WHERE tenant_id=NEW.tenant_id AND ownership_id=o.id AND id=NEW.revision_id;
                SELECT * INTO STRICT review_record FROM master_ownership_reviews WHERE tenant_id=NEW.tenant_id AND ownership_id=o.id AND id=NEW.review_id;
                SELECT (CURRENT_TIMESTAMP AT TIME ZONE timezone)::date INTO today FROM tenants WHERE id=NEW.tenant_id;
                IF o.status<>'confirmed' OR o.confirmed_review_id<>NEW.review_id OR r.version<>o.version OR r.id<>review_record.revision_id OR NEW.payload_sha256<>r.payload_sha256 OR review_record.decision<>'confirmed' OR EXISTS (SELECT 1 FROM master_ownership_revisions WHERE tenant_id=NEW.tenant_id AND ownership_id=o.id AND recorded_by=NEW.actor_id) OR NEW.valid_from IS DISTINCT FROM (r.snapshot->>'valid_from')::date OR NEW.valid_until IS DISTINCT FROM (r.snapshot->>'valid_until')::date OR NEW.valid_from>today OR (NEW.valid_until IS NOT NULL AND NEW.valid_until<today) THEN RAISE EXCEPTION 'Activation requires current reviewed version, distinct actor and applicable interval' USING ERRCODE='23514'; END IF;
                IF EXISTS (SELECT 1 FROM master_ownership_activations a JOIN master_ownerships p ON p.tenant_id=a.tenant_id AND p.id=a.ownership_id JOIN master_ownership_revisions pr ON pr.tenant_id=a.tenant_id AND pr.id=a.revision_id WHERE a.tenant_id=NEW.tenant_id AND p.recording_id=o.recording_id AND p.profile=o.profile AND daterange(a.valid_from,a.valid_until,'[]') && daterange(NEW.valid_from,NEW.valid_until,'[]') AND (r.snapshot->>'territory_mode'='worldwide' OR pr.snapshot->>'territory_mode'='worldwide' OR EXISTS (SELECT 1 FROM master_ownership_countries x JOIN master_ownership_countries y ON y.tenant_id=x.tenant_id AND y.country_code=x.country_code WHERE x.tenant_id=NEW.tenant_id AND x.revision_id=r.id AND y.revision_id=pr.id))) THEN RAISE EXCEPTION 'Conflicting ownership scope and interval' USING ERRCODE='23514'; END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER master_ownership_activation_validated BEFORE INSERT ON master_ownership_activations FOR EACH ROW EXECUTE FUNCTION validate_master_ownership_activation();
            CREATE OR REPLACE FUNCTION check_master_ownership_workflow_links() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE o record;
            BEGIN
                IF TG_TABLE_NAME='master_ownerships' THEN SELECT * INTO STRICT o FROM master_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.id;
                ELSE SELECT * INTO STRICT o FROM master_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.ownership_id; END IF;
                IF TG_TABLE_NAME='master_ownership_reviews' THEN
                    IF NEW.decision='confirmed' AND o.confirmed_review_id IS DISTINCT FROM NEW.id THEN RAISE EXCEPTION 'Confirmed review must freeze its ownership' USING ERRCODE='23514'; END IF;
                END IF;
                IF TG_TABLE_NAME='master_ownership_activations' AND o.activation_id IS DISTINCT FROM NEW.id THEN RAISE EXCEPTION 'Activation must be linked to ownership' USING ERRCODE='23514'; END IF;
                IF o.status<>'draft' AND NOT EXISTS (SELECT 1 FROM master_ownership_reviews v JOIN master_ownership_revisions r ON r.tenant_id=v.tenant_id AND r.id=v.revision_id WHERE v.tenant_id=o.tenant_id AND v.id=o.confirmed_review_id AND v.ownership_id=o.id AND v.decision='confirmed' AND r.version=o.version) THEN RAISE EXCEPTION 'Missing exact confirmation' USING ERRCODE='23514'; END IF;
                IF o.status='active' AND NOT EXISTS (SELECT 1 FROM master_ownership_activations WHERE tenant_id=o.tenant_id AND id=o.activation_id AND ownership_id=o.id AND review_id=o.confirmed_review_id) THEN RAISE EXCEPTION 'Missing exact activation' USING ERRCODE='23514'; END IF; RETURN NULL;
            END; $$;
            CREATE CONSTRAINT TRIGGER master_ownership_workflow_links AFTER INSERT OR UPDATE ON master_ownerships DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_master_ownership_workflow_links();
            CREATE CONSTRAINT TRIGGER master_ownership_review_freezes AFTER INSERT ON master_ownership_reviews DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_master_ownership_workflow_links();
            CREATE CONSTRAINT TRIGGER master_ownership_activation_links AFTER INSERT ON master_ownership_activations DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_master_ownership_workflow_links();
            SQL);
        foreach (['reviews', 'activations'] as $kind) {
            $table = 'master_ownership_'.$kind;
            DB::statement("CREATE TRIGGER {$table}_immutable BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION reject_master_ownership_history_mutation()");
            DB::statement("CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION reject_master_ownership_history_mutation()");
        }
        foreach (self::CAPS as $code) {
            DB::table('permissions')->insertOrIgnore(['id' => (string) Str::uuid(), 'code' => $code]);
        }
        $permissions = DB::table('permissions')->whereIn('code', self::CAPS)->pluck('id');
        DB::table('roles')->where('system_kind', 'owner')->orderBy('id')->each(function ($role) use ($permissions) {
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $permission, 'is_delegable' => true]);
            }
            DB::table('audit_events')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $role->tenant_id, 'actor_type' => 'migration', 'actor_id' => null, 'action' => 'access.master_review.upgraded', 'resource_type' => 'role', 'resource_id' => $role->id, 'occurred_at' => now(), 'changes' => json_encode(['source' => '2026_12_07_000007', 'capabilities' => self::CAPS], JSON_THROW_ON_ERROR)]);
        });
    }

    public function down(): void
    {
        $permissions = DB::table('permissions')->whereIn('code', self::CAPS)->pluck('id');
        if (DB::table('master_ownerships')->exists() || DB::table('audit_events')->where('action', 'access.master_review.upgraded')->exists() || DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->whereIn('permission_id', $permissions)->whereNull('roles.system_kind')->exists() || collect(self::CAPS)->contains(fn ($code) => DB::table('team_invitation_roles')->whereJsonContains('snapshot->permissions', [['code' => $code]])->exists())) {
            throw new RuntimeException('Ownership review history must be preserved; use a forward migration.');
        }
        foreach (['master_ownership_workflow', 'master_ownership_workflow_links'] as $trigger) {
            DB::statement("DROP TRIGGER {$trigger} ON master_ownerships");
        }
        foreach (['master_ownership_revision_draft'] as $trigger) {
            DB::statement("DROP TRIGGER {$trigger} ON master_ownership_revisions");
        }
        DB::statement('ALTER TABLE master_ownerships DROP CONSTRAINT master_ownership_draft_valid');
        Schema::table('master_ownerships', function (Blueprint $t) {
            foreach (['master_ownership_source_fk', 'master_ownership_confirmation_fk', 'master_ownership_activation_fk'] as $fk) {
                $t->dropForeign($fk);
            }$t->dropColumn(['source_ownership_id', 'source_revision_id', 'confirmed_review_id', 'activation_id']);
        });
        foreach (['activations', 'reviews'] as $kind) {
            Schema::drop('master_ownership_'.$kind);
        }
        Schema::table('master_ownership_revisions', fn (Blueprint $t) => $t->dropUnique('master_ownership_revision_identity'));
        foreach (['protect_master_ownership_workflow', 'master_ownership_revision_requires_draft', 'validate_master_ownership_review', 'validate_master_ownership_activation', 'check_master_ownership_workflow_links'] as $function) {
            DB::statement("DROP FUNCTION {$function}()");
        }
        DB::statement("ALTER TABLE master_ownerships ADD CONSTRAINT master_ownership_draft_valid CHECK (status='draft' AND profile='master_general_v1' AND version>0 AND recording_version>0 AND length(trim(recording_title))>0)");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_master_ownership_identity() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF (NEW.id,NEW.tenant_id,NEW.recording_id,NEW.recording_title,NEW.recording_version,NEW.profile,NEW.created_by,NEW.created_at) IS DISTINCT FROM (OLD.id,OLD.tenant_id,OLD.recording_id,OLD.recording_title,OLD.recording_version,OLD.profile,OLD.created_by,OLD.created_at) THEN
                    RAISE EXCEPTION 'Ownership resource and provenance cannot change' USING ERRCODE='23514';
                END IF;
                IF NEW.version<>OLD.version+1 THEN RAISE EXCEPTION 'A draft update must advance one revision' USING ERRCODE='23514'; END IF;
                RETURN NEW;
            END; $$;
            SQL);
        DB::table('role_permissions')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
    }
};
