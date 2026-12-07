<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CAPABILITIES = ['catalog.release.view', 'catalog.release.create', 'catalog.release.update', 'catalog.release.share'];

    public function up(): void
    {
        Schema::create('releases', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->string('title');
            $t->string('release_type', 20)->nullable();
            $t->string('upc', 32)->nullable();
            $t->date('release_date')->nullable();
            $t->string('status', 20)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $t->timestampsTz();
            $t->unique(['tenant_id', 'id']);
            $t->index(['tenant_id', 'title']);
            $t->index(['tenant_id', 'upc']);
        });
        Schema::create('release_recordings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('release_id');
            $t->uuid('recording_id');
            $t->unsignedInteger('disc_number');
            $t->unsignedInteger('position');
            $t->string('recording_title');
            $t->string('version_name', 120)->nullable();
            $t->foreign(['tenant_id', 'release_id'])->references(['tenant_id', 'id'])->on('releases')->restrictOnDelete();
            $t->foreign(['tenant_id', 'recording_id'])->references(['tenant_id', 'id'])->on('recordings')->restrictOnDelete();
            $t->unique(['tenant_id', 'release_id', 'disc_number', 'position'], 'release_track_order');
            $t->index(['tenant_id', 'recording_id']);
        });
        Schema::create('release_revisions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('release_id');
            $t->unsignedInteger('version');
            $t->jsonb('snapshot');
            $t->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $t->timestampTz('recorded_at');
            $t->foreign(['tenant_id', 'release_id'])->references(['tenant_id', 'id'])->on('releases')->restrictOnDelete();
            $t->unique(['tenant_id', 'release_id', 'version']);
        });
        DB::statement("ALTER TABLE releases ADD CONSTRAINT release_valid CHECK (status = 'draft' AND version > 0 AND length(trim(title)) > 0 AND (release_type IS NULL OR release_type IN ('single','ep','album','compilation','other')))");
        DB::statement('ALTER TABLE release_recordings ADD CONSTRAINT release_track_valid CHECK (disc_number BETWEEN 1 AND 999 AND position BETWEEN 1 AND 9999 AND length(trim(recording_title)) > 0)');
        DB::statement('ALTER TABLE release_revisions ADD CONSTRAINT release_revision_valid CHECK (version > 0)');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_release_revision_mutation() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'Release revisions are immutable' USING ERRCODE = '23514'; END;
            $$;
            CREATE TRIGGER release_revision_immutable BEFORE UPDATE OR DELETE ON release_revisions FOR EACH ROW EXECUTE FUNCTION reject_release_revision_mutation();
            CREATE TRIGGER release_revision_no_truncate BEFORE TRUNCATE ON release_revisions FOR EACH STATEMENT EXECUTE FUNCTION reject_release_revision_mutation();
            SQL);
        foreach (['resource_invitations', 'resource_grants'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->uuid('release_id')->nullable();
                $t->foreign(['tenant_id', 'release_id'])->references(['tenant_id', 'id'])->on('releases')->restrictOnDelete();
                $t->index(['tenant_id', 'release_id']);
            });
        }
        Schema::table('resource_invitations', fn (Blueprint $t) => $t->unique(['tenant_id', 'id', 'release_id'], 'release_invitation_target'));
        Schema::table('resource_grants', fn (Blueprint $t) => $t->foreign(['tenant_id', 'invitation_id', 'release_id'], 'release_grant_invitation')->references(['tenant_id', 'id', 'release_id'])->on('resource_invitations')->restrictOnDelete());
        $this->constraints(true);
        foreach (self::CAPABILITIES as $code) {
            DB::table('permissions')->insertOrIgnore(['id' => (string) Str::uuid(), 'code' => $code]);
        }
        $permissions = DB::table('permissions')->whereIn('code', self::CAPABILITIES)->pluck('id');
        // Bounded owner upgrade; pause writers/workers. Preserve previous grant epochs.
        DB::table('roles')->where('system_kind', 'owner')->orderBy('id')->each(function ($role) use ($permissions) {
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $permission, 'is_delegable' => true]);
            }
            DB::table('audit_events')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $role->tenant_id, 'actor_type' => 'migration', 'actor_id' => null, 'action' => 'access.releases.upgraded', 'resource_type' => 'role', 'resource_id' => $role->id, 'occurred_at' => now(), 'changes' => json_encode(['source' => '2026_12_07_000002', 'capabilities' => self::CAPABILITIES], JSON_THROW_ON_ERROR)]);
        });
    }

    private function constraints(bool $release): void
    {
        $targets = 'document_version_id,work_id,recording_id,artist_profile_id'.($release ? ',release_id' : '');
        $cases = "(document_version_id IS NOT NULL AND ((capability = 'documents.view' AND projection = 'metadata') OR (capability = 'documents.download' AND projection = 'file')))";
        $purpose = "(purpose = 'document_version_access' AND document_version_id IS NOT NULL)";
        foreach (['work', 'recording', 'artist_profile', ...($release ? ['release'] : [])] as $kind) {
            $disclosure = $kind === 'release' ? 'tracks' : 'credits';
            $cases .= " OR ({$kind}_id IS NOT NULL AND ((capability = 'catalog.{$kind}.view' AND projection IN ('summary','{$disclosure}')) OR (capability = 'catalog.{$kind}.update' AND projection = 'editor')))";
            $purpose .= " OR (purpose = '{$kind}_access' AND {$kind}_id IS NOT NULL)";
        }
        foreach (['resource_invitations', 'resource_grants'] as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_one_target, DROP CONSTRAINT {$table}_projection");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_one_target CHECK (num_nonnulls({$targets}) = 1)");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_projection CHECK ({$cases})");
        }
        DB::statement('ALTER TABLE resource_invitations DROP CONSTRAINT resource_invitation_state');
        DB::statement("ALTER TABLE resource_invitations ADD CONSTRAINT resource_invitation_state CHECK (({$purpose}) AND status IN ('pending','accepted','revoked') AND delivery_version > 0 AND delivery_attempts >= 0 AND delivery_status IN ('pending','sent','simulated','failed','blocked') AND ((status = 'accepted' AND accepted_at IS NOT NULL AND accepted_by_id IS NOT NULL) OR (status <> 'accepted' AND accepted_at IS NULL AND accepted_by_id IS NULL)))");
    }

    public function down(): void
    {
        $permissions = DB::table('permissions')->whereIn('code', self::CAPABILITIES)->pluck('id');
        if (DB::table('releases')->exists() || DB::table('audit_events')->where('action', 'access.releases.upgraded')->exists()
            || DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->whereIn('permission_id', $permissions)->whereNull('roles.system_kind')->exists()
            || collect(self::CAPABILITIES)->contains(fn ($code) => DB::table('team_invitation_roles')->whereJsonContains('snapshot->permissions', [['code' => $code]])->exists())) {
            throw new RuntimeException('Release history must be preserved; use a forward migration.');
        }
        $this->constraints(false);
        Schema::table('resource_grants', fn (Blueprint $t) => $t->dropForeign('release_grant_invitation'));
        Schema::table('resource_invitations', fn (Blueprint $t) => $t->dropUnique('release_invitation_target'));
        foreach (['resource_grants', 'resource_invitations'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropForeign(['tenant_id', 'release_id']);
                $t->dropColumn('release_id');
            });
        }
        Schema::drop('release_revisions');
        DB::statement('DROP FUNCTION reject_release_revision_mutation()');
        Schema::drop('release_recordings');
        Schema::drop('releases');
        DB::table('role_permissions')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
    }
};
