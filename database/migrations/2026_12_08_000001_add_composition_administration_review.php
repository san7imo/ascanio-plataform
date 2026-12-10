<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CAPS = ['rights.composition_administration.confirm', 'rights.composition_administration.activate'];

    public function up(): void
    {
        Schema::table('composition_administration_revisions', fn (Blueprint $t) => $t->unique(['tenant_id', 'administration_id', 'id'], 'admin_workflow_revision_identity'));
        Schema::table('composition_administrations', function (Blueprint $t) {
            foreach (['source_administration_id', 'correction_revision_id', 'confirmed_review_id', 'activation_id'] as $field) {
                $t->uuid($field)->nullable();
            }
            $t->foreign(['tenant_id', 'source_administration_id', 'correction_revision_id'], 'admin_workflow_source_fk')->references(['tenant_id', 'administration_id', 'id'])->on('composition_administration_revisions')->restrictOnDelete();
        });
        Schema::create('composition_administration_reviews', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('administration_id');
            $t->uuid('revision_id');
            $t->char('payload_sha256', 64);
            $t->string('decision', 20);
            $t->jsonb('conditions');
            $t->text('justification');
            $t->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $t->uuid('request_key');
            $t->char('request_hash', 64);
            $t->timestampTz('recorded_at');
            $t->foreign(['tenant_id', 'administration_id', 'revision_id'], 'admin_workflow_review_revision_fk')->references(['tenant_id', 'administration_id', 'id'])->on('composition_administration_revisions')->restrictOnDelete();
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'administration_id', 'id'], 'admin_workflow_review_identity');
            $t->unique(['tenant_id', 'actor_id', 'request_key'], 'admin_workflow_review_request_unique');
        });
        Schema::create('composition_administration_activations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('administration_id');
            $t->uuid('revision_id');
            $t->uuid('review_id');
            $t->char('payload_sha256', 64);
            $t->date('valid_from');
            $t->date('valid_until')->nullable();
            $t->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $t->uuid('request_key');
            $t->char('request_hash', 64);
            $t->timestampTz('recorded_at');
            $t->foreign(['tenant_id', 'administration_id', 'revision_id'], 'admin_workflow_activation_revision_fk')->references(['tenant_id', 'administration_id', 'id'])->on('composition_administration_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'administration_id', 'review_id'], 'admin_workflow_activation_review_fk')->references(['tenant_id', 'administration_id', 'id'])->on('composition_administration_reviews')->restrictOnDelete();
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'administration_id', 'id'], 'admin_workflow_activation_identity');
            $t->unique(['tenant_id', 'administration_id'], 'admin_workflow_one_activation');
            $t->unique(['tenant_id', 'actor_id', 'request_key'], 'admin_workflow_activation_request_unique');
        });
        Schema::table('composition_administrations', function (Blueprint $t) {
            $t->foreign(['tenant_id', 'id', 'confirmed_review_id'], 'admin_workflow_confirmation_fk')->references(['tenant_id', 'administration_id', 'id'])->on('composition_administration_reviews')->restrictOnDelete();
            $t->foreign(['tenant_id', 'id', 'activation_id'], 'admin_workflow_activation_fk')->references(['tenant_id', 'administration_id', 'id'])->on('composition_administration_activations')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE composition_administrations DROP CONSTRAINT admin_draft_valid');
        DB::statement("ALTER TABLE composition_administrations ADD CONSTRAINT admin_draft_valid CHECK (status IN ('draft','confirmed','active') AND profile='composition_administration_general_v1' AND version>0 AND mandant_version>0 AND source_percentage>0 AND source_percentage<=100 AND length(trim(work_title))>0 AND length(trim(mandant_name))>0 AND ((source_administration_id IS NULL)=(correction_revision_id IS NULL)) AND (source_administration_id IS NULL OR source_administration_id<>id) AND ((status='draft' AND confirmed_review_id IS NULL AND activation_id IS NULL) OR (status='confirmed' AND confirmed_review_id IS NOT NULL AND activation_id IS NULL) OR (status='active' AND confirmed_review_id IS NOT NULL AND activation_id IS NOT NULL)))");
        DB::statement("ALTER TABLE composition_administration_reviews ADD CONSTRAINT admin_workflow_review_valid CHECK (decision IN ('observed','confirmed') AND jsonb_typeof(conditions)='array' AND length(trim(justification))>=10 AND payload_sha256 ~ '^[a-f0-9]{64}$' AND request_hash ~ '^[a-f0-9]{64}$')");
        DB::statement('CREATE UNIQUE INDEX admin_workflow_one_confirmation ON composition_administration_reviews (tenant_id,administration_id) WHERE decision=\'confirmed\'');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_administration_source() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE s record;
            BEGIN
                IF TG_OP='UPDATE' THEN
                    IF (NEW.id,NEW.tenant_id,NEW.work_id,NEW.work_title,NEW.source_ownership_id,NEW.source_revision_id,NEW.source_activation_id,NEW.mandant_party_id,NEW.mandant_name,NEW.mandant_version,NEW.source_percentage,NEW.profile,NEW.created_by,NEW.created_at) IS DISTINCT FROM (OLD.id,OLD.tenant_id,OLD.work_id,OLD.work_title,OLD.source_ownership_id,OLD.source_revision_id,OLD.source_activation_id,OLD.mandant_party_id,OLD.mandant_name,OLD.mandant_version,OLD.source_percentage,OLD.profile,OLD.created_by,OLD.created_at) OR (NEW.version<>OLD.version AND (OLD.status<>'draft' OR NEW.status<>'draft' OR NEW.version<>OLD.version+1)) THEN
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
            CREATE OR REPLACE FUNCTION protect_composition_administration_workflow() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE source_record record;
            BEGIN
                IF TG_OP='UPDATE' THEN
                    IF (NEW.source_administration_id,NEW.correction_revision_id,NEW.created_at) IS DISTINCT FROM (OLD.source_administration_id,OLD.correction_revision_id,OLD.created_at)
                        OR (OLD.status<>'draft' AND NEW.version<>OLD.version)
                        OR (NEW.status<>OLD.status AND NOT ((OLD.status='draft' AND NEW.status='confirmed') OR (OLD.status='confirmed' AND NEW.status='active')))
                        OR (OLD.confirmed_review_id IS NOT NULL AND NEW.confirmed_review_id IS DISTINCT FROM OLD.confirmed_review_id)
                        OR (OLD.activation_id IS NOT NULL AND NEW.activation_id IS DISTINCT FROM OLD.activation_id) THEN
                        RAISE EXCEPTION 'Frozen ownership content and workflow cannot be rewritten' USING ERRCODE='23514';
                    END IF;
                ELSE
                    IF NEW.status<>'draft' THEN RAISE EXCEPTION 'Ownership starts as draft' USING ERRCODE='23514'; END IF;
                    IF NEW.source_administration_id IS NOT NULL THEN
                        SELECT * INTO source_record FROM composition_administrations WHERE tenant_id=NEW.tenant_id AND id=NEW.source_administration_id;
                        IF NOT FOUND OR source_record.status='draft' OR source_record.work_id<>NEW.work_id OR source_record.profile<>NEW.profile OR (source_record.source_ownership_id,source_record.source_revision_id,source_record.source_activation_id,source_record.mandant_party_id) IS DISTINCT FROM (NEW.source_ownership_id,NEW.source_revision_id,NEW.source_activation_id,NEW.mandant_party_id) OR NOT EXISTS (SELECT 1 FROM composition_administration_revisions WHERE tenant_id=NEW.tenant_id AND administration_id=source_record.id AND id=NEW.correction_revision_id AND version=source_record.version) THEN RAISE EXCEPTION 'Invalid ownership correction source' USING ERRCODE='23514'; END IF;
                    END IF;
                END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER composition_administration_workflow BEFORE INSERT OR UPDATE ON composition_administrations FOR EACH ROW EXECUTE FUNCTION protect_composition_administration_workflow();
            CREATE OR REPLACE FUNCTION composition_administration_revision_requires_draft() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE owner_record record;
            BEGIN
                SELECT * INTO STRICT owner_record FROM composition_administrations WHERE tenant_id=NEW.tenant_id AND id=NEW.administration_id FOR UPDATE;
                IF owner_record.status<>'draft' THEN RAISE EXCEPTION 'Cannot add revisions to frozen ownership' USING ERRCODE='23514'; END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER composition_administration_revision_draft BEFORE INSERT ON composition_administration_revisions FOR EACH ROW EXECUTE FUNCTION composition_administration_revision_requires_draft();
            CREATE OR REPLACE FUNCTION validate_composition_administration_review() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE o record; r record; expected jsonb; actual jsonb; item jsonb;
            BEGIN
                SELECT * INTO STRICT o FROM composition_administrations WHERE tenant_id=NEW.tenant_id AND id=NEW.administration_id FOR UPDATE;
                SELECT * INTO STRICT r FROM composition_administration_revisions WHERE tenant_id=NEW.tenant_id AND administration_id=o.id AND id=NEW.revision_id;
                IF o.status<>'draft' OR r.version<>o.version OR r.payload_sha256<>NEW.payload_sha256 OR EXISTS (SELECT 1 FROM composition_administration_revisions WHERE tenant_id=NEW.tenant_id AND administration_id=o.id AND recorded_by=NEW.actor_id) THEN RAISE EXCEPTION 'Review must target current draft and a distinct preparer' USING ERRCODE='23514'; END IF;
                SELECT COALESCE(jsonb_agg(document_version_id::text||':'||code ORDER BY document_version_id::text||':'||code),'[]'::jsonb) INTO expected FROM composition_administration_evidence CROSS JOIN (VALUES ('signature'),('representation'),('other')) AS codes(code) WHERE tenant_id=NEW.tenant_id AND revision_id=r.id;
                SELECT COALESCE(jsonb_agg(value->>'document_version_id'||':'||(value->>'code') ORDER BY value->>'document_version_id'||':'||(value->>'code')),'[]'::jsonb) INTO actual FROM jsonb_array_elements(NEW.conditions);
                IF expected IS DISTINCT FROM actual THEN RAISE EXCEPTION 'Review conditions must cover exact sources' USING ERRCODE='23514'; END IF;
                FOR item IN SELECT value FROM jsonb_array_elements(NEW.conditions) LOOP
                    IF (item->>'decision' IN ('pending','satisfied','not_applicable') AND length(trim(item->>'justification'))>=5) IS NOT TRUE THEN RAISE EXCEPTION 'Explicit condition decision required' USING ERRCODE='23514'; END IF;
                    IF item->>'decision'='not_applicable' AND EXISTS (SELECT 1 FROM composition_administration_requirements WHERE tenant_id=NEW.tenant_id AND revision_id=r.id AND document_version_id::text=item->>'document_version_id' AND code=item->>'code') THEN RAISE EXCEPTION 'Required source condition cannot be waived' USING ERRCODE='23514'; END IF;
                END LOOP;
                IF NEW.decision='confirmed' THEN
                    IF expected='[]'::jsonb OR EXISTS (SELECT 1 FROM jsonb_array_elements(NEW.conditions) WHERE value->>'decision'='pending') OR r.administrator_party_id IS NULL OR r.percentage IS NULL OR r.percentage<=0 OR r.percentage>100 OR r.snapshot->>'territory_mode'='unspecified' OR r.snapshot->>'valid_from' IS NULL OR r.snapshot->>'end_mode'='unspecified' THEN RAISE EXCEPTION 'Incomplete ownership cannot be confirmed' USING ERRCODE='23514'; END IF;
                END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER admin_workflow_review_validated BEFORE INSERT ON composition_administration_reviews FOR EACH ROW EXECUTE FUNCTION validate_composition_administration_review();
            CREATE OR REPLACE FUNCTION validate_composition_administration_activation() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE o record; r record; review_record record; today date;
            BEGIN
                SELECT * INTO STRICT o FROM composition_administrations WHERE tenant_id=NEW.tenant_id AND id=NEW.administration_id FOR UPDATE;
                PERFORM id FROM composition_ownerships WHERE tenant_id=NEW.tenant_id AND id=o.source_ownership_id FOR UPDATE;
                SELECT * INTO STRICT r FROM composition_administration_revisions WHERE tenant_id=NEW.tenant_id AND administration_id=o.id AND id=NEW.revision_id;
                SELECT * INTO STRICT review_record FROM composition_administration_reviews WHERE tenant_id=NEW.tenant_id AND administration_id=o.id AND id=NEW.review_id;
                SELECT (CURRENT_TIMESTAMP AT TIME ZONE timezone)::date INTO today FROM tenants WHERE id=NEW.tenant_id;
                IF o.status<>'confirmed' OR o.confirmed_review_id<>NEW.review_id OR r.version<>o.version OR r.id<>review_record.revision_id OR NEW.payload_sha256<>r.payload_sha256 OR review_record.decision<>'confirmed' OR EXISTS (SELECT 1 FROM composition_administration_revisions WHERE tenant_id=NEW.tenant_id AND administration_id=o.id AND recorded_by=NEW.actor_id) OR NEW.valid_from IS DISTINCT FROM (r.snapshot->>'valid_from')::date OR NEW.valid_until IS DISTINCT FROM (r.snapshot->>'valid_until')::date OR NEW.valid_from>today OR (NEW.valid_until IS NOT NULL AND NEW.valid_until<today) THEN RAISE EXCEPTION 'Activation requires current reviewed version, distinct actor and applicable interval' USING ERRCODE='23514'; END IF;
                IF EXISTS (SELECT 1 FROM composition_administration_activations a JOIN composition_administrations p ON p.tenant_id=a.tenant_id AND p.id=a.administration_id JOIN composition_administration_revisions pr ON pr.tenant_id=a.tenant_id AND pr.id=a.revision_id WHERE a.tenant_id=NEW.tenant_id AND p.source_ownership_id=o.source_ownership_id AND p.source_revision_id=o.source_revision_id AND p.mandant_party_id=o.mandant_party_id AND p.profile=o.profile AND daterange(a.valid_from,a.valid_until,'[]') && daterange(NEW.valid_from,NEW.valid_until,'[]') AND (r.snapshot->>'territory_mode'='worldwide' OR pr.snapshot->>'territory_mode'='worldwide' OR EXISTS (SELECT 1 FROM composition_administration_countries x JOIN composition_administration_countries y ON y.tenant_id=x.tenant_id AND y.country_code=x.country_code WHERE x.tenant_id=NEW.tenant_id AND x.revision_id=r.id AND y.revision_id=pr.id))) THEN RAISE EXCEPTION 'Conflicting ownership scope and interval' USING ERRCODE='23514'; END IF;
                RETURN NEW;
            END; $$;
            CREATE TRIGGER composition_administration_activation_validated BEFORE INSERT ON composition_administration_activations FOR EACH ROW EXECUTE FUNCTION validate_composition_administration_activation();
            CREATE OR REPLACE FUNCTION check_composition_administration_workflow_links() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE o record;
            BEGIN
                IF TG_TABLE_NAME='composition_administrations' THEN SELECT * INTO STRICT o FROM composition_administrations WHERE tenant_id=NEW.tenant_id AND id=NEW.id;
                ELSE SELECT * INTO STRICT o FROM composition_administrations WHERE tenant_id=NEW.tenant_id AND id=NEW.administration_id; END IF;
                IF TG_TABLE_NAME='composition_administration_reviews' THEN
                    IF NEW.decision='confirmed' AND o.confirmed_review_id IS DISTINCT FROM NEW.id THEN RAISE EXCEPTION 'Confirmed review must freeze its ownership' USING ERRCODE='23514'; END IF;
                END IF;
                IF TG_TABLE_NAME='composition_administration_activations' AND o.activation_id IS DISTINCT FROM NEW.id THEN RAISE EXCEPTION 'Activation must be linked to ownership' USING ERRCODE='23514'; END IF;
                IF o.status<>'draft' AND NOT EXISTS (SELECT 1 FROM composition_administration_reviews v JOIN composition_administration_revisions r ON r.tenant_id=v.tenant_id AND r.id=v.revision_id WHERE v.tenant_id=o.tenant_id AND v.id=o.confirmed_review_id AND v.administration_id=o.id AND v.decision='confirmed' AND r.version=o.version) THEN RAISE EXCEPTION 'Missing exact confirmation' USING ERRCODE='23514'; END IF;
                IF o.status='active' AND NOT EXISTS (SELECT 1 FROM composition_administration_activations WHERE tenant_id=o.tenant_id AND id=o.activation_id AND administration_id=o.id AND review_id=o.confirmed_review_id) THEN RAISE EXCEPTION 'Missing exact activation' USING ERRCODE='23514'; END IF; RETURN NULL;
            END; $$;
            CREATE CONSTRAINT TRIGGER composition_administration_workflow_links AFTER INSERT OR UPDATE ON composition_administrations DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_composition_administration_workflow_links();
            CREATE CONSTRAINT TRIGGER composition_administration_review_freezes AFTER INSERT ON composition_administration_reviews DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_composition_administration_workflow_links();
            CREATE CONSTRAINT TRIGGER composition_administration_activation_links AFTER INSERT ON composition_administration_activations DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION check_composition_administration_workflow_links();
            SQL);
        foreach (['reviews', 'activations'] as $kind) {
            $table = 'composition_administration_'.$kind;
            DB::statement("CREATE TRIGGER {$table}_immutable BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION reject_administration_history_mutation()");
            DB::statement("CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table} FOR EACH STATEMENT EXECUTE FUNCTION reject_administration_history_mutation()");
        }
        foreach (self::CAPS as $code) {
            DB::table('permissions')->insertOrIgnore(['id' => (string) Str::uuid(), 'code' => $code]);
        }
        $permissions = DB::table('permissions')->whereIn('code', self::CAPS)->pluck('id');
        DB::table('roles')->where('system_kind', 'owner')->orderBy('id')->each(function ($role) use ($permissions) {
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $permission, 'is_delegable' => true]);
            }
            DB::table('audit_events')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $role->tenant_id, 'actor_type' => 'migration', 'actor_id' => null, 'action' => 'access.administration_review.upgraded', 'resource_type' => 'role', 'resource_id' => $role->id, 'occurred_at' => now(), 'changes' => json_encode(['source' => '2026_12_08_000001', 'capabilities' => self::CAPS], JSON_THROW_ON_ERROR)]);
        });
    }

    public function down(): void
    {
        $permissions = DB::table('permissions')->whereIn('code', self::CAPS)->pluck('id');
        if (DB::table('composition_administrations')->exists() || DB::table('audit_events')->where('action', 'access.administration_review.upgraded')->exists() || DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->whereIn('permission_id', $permissions)->whereNull('roles.system_kind')->exists() || collect(self::CAPS)->contains(fn ($code) => DB::table('team_invitation_roles')->whereJsonContains('snapshot->permissions', [['code' => $code]])->exists())) {
            throw new RuntimeException('Ownership review history must be preserved; use a forward migration.');
        }
        foreach (['composition_administration_workflow', 'composition_administration_workflow_links'] as $trigger) {
            DB::statement("DROP TRIGGER {$trigger} ON composition_administrations");
        }
        foreach (['composition_administration_revision_draft'] as $trigger) {
            DB::statement("DROP TRIGGER {$trigger} ON composition_administration_revisions");
        }
        DB::statement('ALTER TABLE composition_administrations DROP CONSTRAINT admin_draft_valid');
        Schema::table('composition_administrations', function (Blueprint $t) {
            foreach (['admin_workflow_source_fk', 'admin_workflow_confirmation_fk', 'admin_workflow_activation_fk'] as $fk) {
                $t->dropForeign($fk);
            }$t->dropColumn(['source_administration_id', 'correction_revision_id', 'confirmed_review_id', 'activation_id']);
        });
        foreach (['activations', 'reviews'] as $kind) {
            Schema::drop('composition_administration_'.$kind);
        }
        Schema::table('composition_administration_revisions', fn (Blueprint $t) => $t->dropUnique('admin_workflow_revision_identity'));
        foreach (['protect_composition_administration_workflow', 'composition_administration_revision_requires_draft', 'validate_composition_administration_review', 'validate_composition_administration_activation', 'check_composition_administration_workflow_links'] as $function) {
            DB::statement("DROP FUNCTION {$function}()");
        }
        DB::statement("ALTER TABLE composition_administrations ADD CONSTRAINT admin_draft_valid CHECK (status='draft' AND profile='composition_administration_general_v1' AND version>0 AND mandant_version>0 AND source_percentage>0 AND source_percentage<=100 AND length(trim(work_title))>0 AND length(trim(mandant_name))>0)");
        DB::unprepared(<<<'SQL'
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
            SQL);
        DB::table('role_permissions')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
    }
};
