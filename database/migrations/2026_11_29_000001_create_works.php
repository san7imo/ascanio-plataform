<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CAPABILITIES = ['catalog.work.view', 'catalog.work.create', 'catalog.work.update', 'catalog.work.share'];

    public function up(): void
    {
        Schema::create('contributor_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();
            $table->string('name', 80);
        });
        foreach (['composer' => 'Compositor/a', 'lyricist' => 'Letrista', 'arranger' => 'Arreglista', 'translator' => 'Adaptador/a o traductor/a'] as $code => $name) {
            DB::table('contributor_roles')->insert(['id' => (string) Str::uuid(), 'code' => $code, 'name' => $name]);
        }
        Schema::create('works', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('title');
            $table->jsonb('alternate_titles')->default('[]');
            $table->string('language', 35)->nullable();
            $table->text('lyrics')->nullable();
            $table->string('iswc', 32)->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'title']);
            $table->index(['tenant_id', 'iswc']);
        });
        Schema::create('work_contributors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('work_id');
            $table->uuid('tenant_party_id');
            $table->foreignUuid('contributor_role_id')->constrained('contributor_roles')->restrictOnDelete();
            $table->string('credited_name');
            $table->unsignedInteger('position');
            $table->foreign(['tenant_id', 'work_id'])->references(['tenant_id', 'id'])->on('works')->restrictOnDelete();
            $table->foreign(['tenant_id', 'tenant_party_id'])->references(['tenant_id', 'id'])->on('tenant_parties')->restrictOnDelete();
            $table->unique(['tenant_id', 'work_id', 'position']);
            $table->unique(['tenant_id', 'work_id', 'tenant_party_id', 'contributor_role_id'], 'work_credit_unique');
        });
        Schema::create('work_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('work_id');
            $table->unsignedInteger('version');
            $table->jsonb('snapshot');
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('recorded_at');
            $table->foreign(['tenant_id', 'work_id'])->references(['tenant_id', 'id'])->on('works')->restrictOnDelete();
            $table->unique(['tenant_id', 'work_id', 'version']);
        });
        DB::statement("ALTER TABLE works ADD CONSTRAINT work_draft CHECK (status = 'draft' AND version > 0 AND length(trim(title)) > 0 AND jsonb_typeof(alternate_titles) = 'array')");
        DB::statement('ALTER TABLE work_contributors ADD CONSTRAINT work_credit_valid CHECK (position > 0 AND length(trim(credited_name)) > 0)');
        DB::statement('ALTER TABLE work_revisions ADD CONSTRAINT work_revision_valid CHECK (version > 0)');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_work_revision_mutation() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'Work revisions are immutable' USING ERRCODE = '23514'; END;
            $$;
            CREATE TRIGGER work_revision_immutable BEFORE UPDATE OR DELETE ON work_revisions FOR EACH ROW EXECUTE FUNCTION reject_work_revision_mutation();
            CREATE TRIGGER work_revision_no_truncate BEFORE TRUNCATE ON work_revisions FOR EACH STATEMENT EXECUTE FUNCTION reject_work_revision_mutation();
            SQL);
        foreach (['resource_invitations', 'resource_grants'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->uuid('document_version_id')->nullable()->change();
                $table->uuid('work_id')->nullable();
                $table->foreign(['tenant_id', 'work_id'])->references(['tenant_id', 'id'])->on('works')->restrictOnDelete();
                $table->index(['tenant_id', 'work_id']);
            });
            DB::statement("ALTER TABLE {$name} DROP CONSTRAINT {$name}_one_target, DROP CONSTRAINT {$name}_projection");
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_one_target CHECK (num_nonnulls(document_version_id, work_id) = 1)");
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_projection CHECK ((document_version_id IS NOT NULL AND ((capability = 'documents.view' AND projection = 'metadata') OR (capability = 'documents.download' AND projection = 'file'))) OR (work_id IS NOT NULL AND ((capability = 'catalog.work.view' AND projection IN ('summary','credits')) OR (capability = 'catalog.work.update' AND projection = 'editor'))))");
        }
        Schema::table('resource_invitations', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id', 'work_id'], 'resource_invitation_work_target');
        });
        Schema::table('resource_grants', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'invitation_id', 'work_id'], 'resource_grant_work_invitation')->references(['tenant_id', 'id', 'work_id'])->on('resource_invitations')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE resource_invitations DROP CONSTRAINT resource_invitation_state');
        DB::statement("ALTER TABLE resource_invitations ADD CONSTRAINT resource_invitation_state CHECK (((purpose = 'document_version_access' AND document_version_id IS NOT NULL) OR (purpose = 'work_access' AND work_id IS NOT NULL)) AND status IN ('pending','accepted','revoked') AND delivery_version > 0 AND delivery_attempts >= 0 AND delivery_status IN ('pending','sent','simulated','failed','blocked') AND ((status = 'accepted' AND accepted_at IS NOT NULL AND accepted_by_id IS NOT NULL) OR (status <> 'accepted' AND accepted_at IS NULL AND accepted_by_id IS NULL)))");
        foreach (self::CAPABILITIES as $code) {
            DB::table('permissions')->insertOrIgnore(['id' => (string) Str::uuid(), 'code' => $code]);
        }
        $permissions = DB::table('permissions')->whereIn('code', self::CAPABILITIES)->pluck('id');
        // Explicit bounded migration backfill; pause writers/workers during upgrade.
        DB::table('roles')->where('system_kind', 'owner')->orderBy('id')->each(function ($role) use ($permissions) {
            foreach ($permissions as $id) {
                DB::table('role_permissions')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $id, 'is_delegable' => true]);
            }
            // Existing grants/invitations keep their authority epoch; adding an
            // unrelated catalog bundle does not revoke document collaboration.
            DB::table('audit_events')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $role->tenant_id, 'actor_type' => 'migration', 'actor_id' => null, 'action' => 'access.works.upgraded', 'resource_type' => 'role', 'resource_id' => $role->id, 'occurred_at' => now(), 'changes' => json_encode(['source' => '2026_11_29_000001', 'capabilities' => self::CAPABILITIES], JSON_THROW_ON_ERROR)]);
        });
    }

    public function down(): void
    {
        $permissions = DB::table('permissions')->whereIn('code', self::CAPABILITIES)->pluck('id');
        if (DB::table('works')->exists() || DB::table('resource_invitations')->whereNotNull('work_id')->exists() || DB::table('audit_events')->where('action', 'access.works.upgraded')->exists()
            || DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->whereIn('permission_id', $permissions)->whereNull('roles.system_kind')->exists()
            || collect(self::CAPABILITIES)->contains(fn ($code) => DB::table('team_invitation_roles')->whereJsonContains('snapshot->permissions', [['code' => $code]])->exists())) {
            throw new RuntimeException('Work history must be preserved; use a forward migration.');
        }
        Schema::table('resource_grants', fn (Blueprint $table) => $table->dropForeign('resource_grant_work_invitation'));
        Schema::table('resource_invitations', fn (Blueprint $table) => $table->dropUnique('resource_invitation_work_target'));
        DB::statement('ALTER TABLE resource_invitations DROP CONSTRAINT resource_invitation_state');
        foreach (['resource_grants', 'resource_invitations'] as $name) {
            DB::statement("ALTER TABLE {$name} DROP CONSTRAINT {$name}_one_target, DROP CONSTRAINT {$name}_projection");
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['tenant_id', 'work_id']);
                $table->dropColumn('work_id');
                $table->uuid('document_version_id')->nullable(false)->change();
            });
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_one_target CHECK (num_nonnulls(document_version_id) = 1)");
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_projection CHECK ((capability = 'documents.view' AND projection = 'metadata') OR (capability = 'documents.download' AND projection = 'file'))");
        }
        DB::statement("ALTER TABLE resource_invitations ADD CONSTRAINT resource_invitation_state CHECK (purpose = 'document_version_access' AND status IN ('pending','accepted','revoked') AND delivery_version > 0 AND delivery_attempts >= 0 AND delivery_status IN ('pending','sent','simulated','failed','blocked') AND ((status = 'accepted' AND accepted_at IS NOT NULL AND accepted_by_id IS NOT NULL) OR (status <> 'accepted' AND accepted_at IS NULL AND accepted_by_id IS NULL)))");
        Schema::drop('work_revisions');
        DB::statement('DROP FUNCTION reject_work_revision_mutation()');
        Schema::drop('work_contributors');
        Schema::drop('works');
        Schema::drop('contributor_roles');
        DB::table('role_permissions')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
    }
};
