<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CAPS = ['rights.composition.confirm', 'rights.composition.activate'];

    public function up(): void
    {
        Schema::table('composition_ownership_revisions', fn (Blueprint $t) => $t->unique(['tenant_id', 'ownership_id', 'id'], 'ownership_revision_identity'));
        Schema::table('composition_ownerships', function (Blueprint $t) {
            foreach (['source_ownership_id', 'source_revision_id', 'confirmed_review_id', 'activation_id'] as $field) {
                $t->uuid($field)->nullable();
            }
            $t->foreign(['tenant_id', 'source_ownership_id', 'source_revision_id'], 'ownership_source_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('composition_ownership_revisions')->restrictOnDelete();
        });
        Schema::create('composition_ownership_requirements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('revision_id');
            $t->uuid('document_version_id');
            $t->string('code', 20);
            $t->text('description');
            $t->foreign(['tenant_id', 'revision_id', 'document_version_id'], 'ownership_requirement_source_fk')->references(['tenant_id', 'revision_id', 'document_version_id'])->on('composition_ownership_evidence')->restrictOnDelete();
            $t->unique(['tenant_id', 'revision_id', 'document_version_id', 'code'], 'ownership_requirement_unique');
        });
        Schema::create('composition_ownership_reviews', function (Blueprint $t) {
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
            $t->foreign(['tenant_id', 'ownership_id', 'revision_id'], 'ownership_review_revision_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('composition_ownership_revisions')->restrictOnDelete();
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'ownership_id', 'id'], 'ownership_review_identity');
            $t->unique(['tenant_id', 'actor_id', 'request_key'], 'ownership_review_request_unique');
        });
        Schema::create('composition_ownership_activations', function (Blueprint $t) {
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
            $t->foreign(['tenant_id', 'ownership_id', 'revision_id'], 'ownership_activation_revision_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('composition_ownership_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'ownership_id', 'review_id'], 'ownership_activation_review_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('composition_ownership_reviews')->restrictOnDelete();
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'ownership_id', 'id'], 'ownership_activation_identity');
            $t->unique(['tenant_id', 'ownership_id']);
            $t->unique(['tenant_id', 'actor_id', 'request_key'], 'ownership_activation_request_unique');
        });
        Schema::table('composition_ownerships', function (Blueprint $t) {
            $t->foreign(['tenant_id', 'id', 'confirmed_review_id'], 'ownership_confirmation_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('composition_ownership_reviews')->restrictOnDelete();
            $t->foreign(['tenant_id', 'id', 'activation_id'], 'ownership_activation_fk')->references(['tenant_id', 'ownership_id', 'id'])->on('composition_ownership_activations')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE composition_ownerships DROP CONSTRAINT ownership_draft_valid');
        DB::statement("ALTER TABLE composition_ownerships ADD CONSTRAINT ownership_draft_valid CHECK (status IN ('draft','confirmed','active') AND profile='composition_general_v1' AND version>0 AND length(trim(work_title))>0 AND ((source_ownership_id IS NULL)=(source_revision_id IS NULL)) AND (source_ownership_id IS NULL OR source_ownership_id<>id) AND ((status='draft' AND confirmed_review_id IS NULL AND activation_id IS NULL) OR (status='confirmed' AND confirmed_review_id IS NOT NULL AND activation_id IS NULL) OR (status='active' AND confirmed_review_id IS NOT NULL AND activation_id IS NOT NULL)))");
        DB::statement("ALTER TABLE composition_ownership_requirements ADD CONSTRAINT ownership_requirement_valid CHECK (code IN ('signature','representation','other') AND length(trim(description))>=5)");
        DB::statement("ALTER TABLE composition_ownership_reviews ADD CONSTRAINT ownership_review_valid CHECK (decision IN ('observed','confirmed') AND jsonb_typeof(conditions)='array' AND length(trim(justification))>=10 AND payload_sha256 ~ '^[a-f0-9]{64}$' AND request_hash ~ '^[a-f0-9]{64}$')");
        DB::statement('CREATE UNIQUE INDEX ownership_one_confirmation ON composition_ownership_reviews (tenant_id,ownership_id) WHERE decision=\'confirmed\'');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_ownership_workflow() RETURNS trigger LANGUAGE plpgsql AS $$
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
                        SELECT * INTO source_record FROM composition_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.source_ownership_id;
                        IF NOT FOUND OR source_record.status='draft' OR source_record.work_id<>NEW.work_id OR source_record.profile<>NEW.profile OR NOT EXISTS (SELECT 1 FROM composition_ownership_revisions WHERE tenant_id=NEW.tenant_id AND ownership_id=source_record.id AND id=NEW.source_revision_id AND version=source_record.version) THEN RAISE EXCEPTION 'Invalid ownership correction source' USING ERRCODE='23514'; END IF;
                    END IF;
                END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER ownership_workflow BEFORE INSERT OR UPDATE ON composition_ownerships FOR EACH ROW EXECUTE FUNCTION protect_ownership_workflow();
            CREATE OR REPLACE FUNCTION ownership_revision_requires_draft() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE owner_record record;
            BEGIN
                SELECT * INTO STRICT owner_record FROM composition_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.ownership_id FOR UPDATE;
                IF owner_record.status<>'draft' THEN RAISE EXCEPTION 'Cannot add revisions to frozen ownership' USING ERRCODE='23514'; END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER ownership_revision_draft BEFORE INSERT ON composition_ownership_revisions FOR EACH ROW EXECUTE FUNCTION ownership_revision_requires_draft();
            CREATE OR REPLACE FUNCTION check_ownership_requirements() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE rid uuid; expected jsonb; actual jsonb;
            BEGIN
                IF TG_TABLE_NAME='composition_ownership_revisions' THEN rid:=NEW.id; ELSE rid:=NEW.revision_id; END IF;
                SELECT COALESCE(snapshot->'requirements','[]'::jsonb) INTO expected FROM composition_ownership_revisions WHERE tenant_id=NEW.tenant_id AND id=rid;
                SELECT COALESCE(jsonb_agg(jsonb_build_object('document_version_id',document_version_id::text,'code',code,'description',description) ORDER BY document_version_id,code),'[]'::jsonb) INTO actual FROM composition_ownership_requirements WHERE tenant_id=NEW.tenant_id AND revision_id=rid;
                IF expected IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Exact requirement set mismatch' USING ERRCODE='23514'; END IF; RETURN NULL;
            END; $$;
            CREATE CONSTRAINT TRIGGER ownership_requirements_on_revision AFTER INSERT ON composition_ownership_revisions DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_ownership_requirements();
            CREATE CONSTRAINT TRIGGER ownership_requirements_complete AFTER INSERT ON composition_ownership_requirements DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_ownership_requirements();
            CREATE OR REPLACE FUNCTION validate_ownership_review() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE o record; r record; expected jsonb; actual jsonb; item jsonb;
            BEGIN
                SELECT * INTO STRICT o FROM composition_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.ownership_id FOR UPDATE;
                SELECT * INTO STRICT r FROM composition_ownership_revisions WHERE tenant_id=NEW.tenant_id AND ownership_id=o.id AND id=NEW.revision_id;
                IF o.status<>'draft' OR r.version<>o.version OR r.payload_sha256<>NEW.payload_sha256 OR EXISTS (SELECT 1 FROM composition_ownership_revisions WHERE tenant_id=NEW.tenant_id AND ownership_id=o.id AND recorded_by=NEW.actor_id) THEN RAISE EXCEPTION 'Review must target current draft and a distinct preparer' USING ERRCODE='23514'; END IF;
                SELECT COALESCE(jsonb_agg(document_version_id::text||':'||code ORDER BY document_version_id::text||':'||code),'[]'::jsonb) INTO expected FROM composition_ownership_evidence CROSS JOIN (VALUES ('signature'),('representation'),('other')) AS codes(code) WHERE tenant_id=NEW.tenant_id AND revision_id=r.id;
                SELECT COALESCE(jsonb_agg(value->>'document_version_id'||':'||(value->>'code') ORDER BY value->>'document_version_id'||':'||(value->>'code')),'[]'::jsonb) INTO actual FROM jsonb_array_elements(NEW.conditions);
                IF expected IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Review conditions must cover exact sources' USING ERRCODE='23514'; END IF;
                FOR item IN SELECT value FROM jsonb_array_elements(NEW.conditions) LOOP
                    IF (item->>'decision' IN ('pending','satisfied','not_applicable') AND length(trim(item->>'justification'))>=5) IS NOT TRUE THEN RAISE EXCEPTION 'Explicit condition decision required' USING ERRCODE='23514'; END IF;
                    IF item->>'decision'='not_applicable' AND EXISTS (SELECT 1 FROM composition_ownership_requirements WHERE tenant_id=NEW.tenant_id AND revision_id=r.id AND document_version_id::text=item->>'document_version_id' AND code=item->>'code') THEN RAISE EXCEPTION 'Required source condition cannot be waived' USING ERRCODE='23514'; END IF;
                END LOOP;
                IF NEW.decision='confirmed' THEN
                    IF expected='[]'::jsonb OR EXISTS (SELECT 1 FROM jsonb_array_elements(NEW.conditions) WHERE value->>'decision'='pending') OR NOT EXISTS (SELECT 1 FROM composition_ownership_holders WHERE tenant_id=NEW.tenant_id AND revision_id=r.id) OR EXISTS (SELECT 1 FROM composition_ownership_holders WHERE tenant_id=NEW.tenant_id AND revision_id=r.id AND percentage IS NULL) OR (SELECT SUM(percentage) FROM composition_ownership_holders WHERE tenant_id=NEW.tenant_id AND revision_id=r.id)<>100 OR r.snapshot->>'territory_mode'='unspecified' OR r.snapshot->>'valid_from' IS NULL OR r.snapshot->>'end_mode'='unspecified' THEN RAISE EXCEPTION 'Incomplete ownership cannot be confirmed' USING ERRCODE='23514'; END IF;
                END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER ownership_review_validated BEFORE INSERT ON composition_ownership_reviews FOR EACH ROW EXECUTE FUNCTION validate_ownership_review();
            CREATE OR REPLACE FUNCTION validate_ownership_activation() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE o record; r record; review_record record; today date;
            BEGIN
                SELECT * INTO STRICT o FROM composition_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.ownership_id FOR UPDATE;
                PERFORM id FROM works WHERE tenant_id=NEW.tenant_id AND id=o.work_id FOR UPDATE;
                SELECT * INTO STRICT r FROM composition_ownership_revisions WHERE tenant_id=NEW.tenant_id AND ownership_id=o.id AND id=NEW.revision_id;
                SELECT * INTO STRICT review_record FROM composition_ownership_reviews WHERE tenant_id=NEW.tenant_id AND ownership_id=o.id AND id=NEW.review_id;
                SELECT (CURRENT_TIMESTAMP AT TIME ZONE timezone)::date INTO today FROM tenants WHERE id=NEW.tenant_id;
                IF o.status<>'confirmed' OR o.confirmed_review_id<>NEW.review_id OR r.version<>o.version OR r.id<>review_record.revision_id OR NEW.payload_sha256<>r.payload_sha256 OR review_record.decision<>'confirmed' OR EXISTS (SELECT 1 FROM composition_ownership_revisions WHERE tenant_id=NEW.tenant_id AND ownership_id=o.id AND recorded_by=NEW.actor_id) OR NEW.valid_from IS DISTINCT FROM (r.snapshot->>'valid_from')::date OR NEW.valid_until IS DISTINCT FROM (r.snapshot->>'valid_until')::date OR NEW.valid_from>today OR (NEW.valid_until IS NOT NULL AND NEW.valid_until<today) THEN RAISE EXCEPTION 'Activation requires current reviewed version, distinct actor and applicable interval' USING ERRCODE='23514'; END IF;
                IF EXISTS (SELECT 1 FROM composition_ownership_activations a JOIN composition_ownerships p ON p.tenant_id=a.tenant_id AND p.id=a.ownership_id JOIN composition_ownership_revisions pr ON pr.tenant_id=a.tenant_id AND pr.id=a.revision_id WHERE a.tenant_id=NEW.tenant_id AND p.work_id=o.work_id AND p.profile=o.profile AND daterange(a.valid_from,a.valid_until,'[]') && daterange(NEW.valid_from,NEW.valid_until,'[]') AND (r.snapshot->>'territory_mode'='worldwide' OR pr.snapshot->>'territory_mode'='worldwide' OR EXISTS (SELECT 1 FROM composition_ownership_countries x JOIN composition_ownership_countries y ON y.tenant_id=x.tenant_id AND y.country_code=x.country_code WHERE x.tenant_id=NEW.tenant_id AND x.revision_id=r.id AND y.revision_id=pr.id))) THEN RAISE EXCEPTION 'Conflicting ownership scope and interval' USING ERRCODE='23514'; END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER ownership_activation_validated BEFORE INSERT ON composition_ownership_activations FOR EACH ROW EXECUTE FUNCTION validate_ownership_activation();
            CREATE OR REPLACE FUNCTION check_ownership_workflow_links() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE o record;
            BEGIN
                IF TG_TABLE_NAME='composition_ownerships' THEN SELECT * INTO STRICT o FROM composition_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.id;
                ELSE SELECT * INTO STRICT o FROM composition_ownerships WHERE tenant_id=NEW.tenant_id AND id=NEW.ownership_id; END IF;
                IF TG_TABLE_NAME='composition_ownership_reviews' THEN
                    IF NEW.decision='confirmed' AND o.confirmed_review_id IS DISTINCT FROM NEW.id THEN RAISE EXCEPTION 'Confirmed review must freeze its ownership' USING ERRCODE='23514'; END IF;
                END IF;
                IF TG_TABLE_NAME='composition_ownership_activations' AND o.activation_id IS DISTINCT FROM NEW.id THEN RAISE EXCEPTION 'Activation must be linked to ownership' USING ERRCODE='23514'; END IF;
                IF o.status<>'draft' AND NOT EXISTS (SELECT 1 FROM composition_ownership_reviews v JOIN composition_ownership_revisions r ON r.tenant_id=v.tenant_id AND r.id=v.revision_id WHERE v.tenant_id=o.tenant_id AND v.id=o.confirmed_review_id AND v.ownership_id=o.id AND v.decision='confirmed' AND r.version=o.version) THEN RAISE EXCEPTION 'Missing exact confirmation' USING ERRCODE='23514'; END IF;
                IF o.status='active' AND NOT EXISTS (SELECT 1 FROM composition_ownership_activations WHERE tenant_id=o.tenant_id AND id=o.activation_id AND ownership_id=o.id AND review_id=o.confirmed_review_id) THEN RAISE EXCEPTION 'Missing exact activation' USING ERRCODE='23514'; END IF; RETURN NULL;
            END; $$;
            CREATE CONSTRAINT TRIGGER ownership_workflow_links AFTER INSERT OR UPDATE ON composition_ownerships DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_ownership_workflow_links();
            CREATE CONSTRAINT TRIGGER ownership_review_freezes AFTER INSERT ON composition_ownership_reviews DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_ownership_workflow_links();
            CREATE CONSTRAINT TRIGGER ownership_activation_links AFTER INSERT ON composition_ownership_activations DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_ownership_workflow_links();
            SQL);
        foreach (['requirements', 'reviews', 'activations'] as $kind) {
            $table = 'composition_ownership_'.$kind;
            DB::statement("CREATE TRIGGER {$table}_immutable BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION reject_ownership_history_mutation()");
            DB::statement("CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION reject_ownership_history_mutation()");
        }
        foreach (self::CAPS as $code) {
            DB::table('permissions')->insertOrIgnore(['id' => (string) Str::uuid(), 'code' => $code]);
        }
        $permissions = DB::table('permissions')->whereIn('code', self::CAPS)->pluck('id');
        DB::table('roles')->where('system_kind', 'owner')->orderBy('id')->each(function ($role) use ($permissions) {
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $permission, 'is_delegable' => true]);
            }
            DB::table('audit_events')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $role->tenant_id, 'actor_type' => 'migration', 'actor_id' => null, 'action' => 'access.composition_review.upgraded', 'resource_type' => 'role', 'resource_id' => $role->id, 'occurred_at' => now(), 'changes' => json_encode(['source' => '2026_12_07_000005', 'capabilities' => self::CAPS], JSON_THROW_ON_ERROR)]);
        });
    }

    public function down(): void
    {
        $permissions = DB::table('permissions')->whereIn('code', self::CAPS)->pluck('id');
        if (DB::table('composition_ownerships')->exists() || DB::table('audit_events')->where('action', 'access.composition_review.upgraded')->exists() || DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->whereIn('permission_id', $permissions)->whereNull('roles.system_kind')->exists() || collect(self::CAPS)->contains(fn ($code) => DB::table('team_invitation_roles')->whereJsonContains('snapshot->permissions', [['code' => $code]])->exists())) {
            throw new RuntimeException('Ownership review history must be preserved; use a forward migration.');
        }
        foreach (['ownership_workflow', 'ownership_workflow_links'] as $trigger) {
            DB::statement("DROP TRIGGER {$trigger} ON composition_ownerships");
        }
        foreach (['ownership_revision_draft', 'ownership_requirements_on_revision'] as $trigger) {
            DB::statement("DROP TRIGGER {$trigger} ON composition_ownership_revisions");
        }
        DB::statement('ALTER TABLE composition_ownerships DROP CONSTRAINT ownership_draft_valid');
        Schema::table('composition_ownerships', function (Blueprint $t) {
            foreach (['ownership_source_fk', 'ownership_confirmation_fk', 'ownership_activation_fk'] as $fk) {
                $t->dropForeign($fk);
            }$t->dropColumn(['source_ownership_id', 'source_revision_id', 'confirmed_review_id', 'activation_id']);
        });
        foreach (['activations', 'reviews', 'requirements'] as $kind) {
            Schema::drop('composition_ownership_'.$kind);
        }
        Schema::table('composition_ownership_revisions', fn (Blueprint $t) => $t->dropUnique('ownership_revision_identity'));
        foreach (['protect_ownership_workflow', 'ownership_revision_requires_draft', 'check_ownership_requirements', 'validate_ownership_review', 'validate_ownership_activation', 'check_ownership_workflow_links'] as $function) {
            DB::statement("DROP FUNCTION {$function}()");
        }
        DB::statement("ALTER TABLE composition_ownerships ADD CONSTRAINT ownership_draft_valid CHECK (status='draft' AND profile='composition_general_v1' AND version>0 AND length(trim(work_title))>0)");
        DB::table('role_permissions')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
    }
};
