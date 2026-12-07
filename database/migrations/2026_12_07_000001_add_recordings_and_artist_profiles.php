<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CAPABILITIES = ['catalog.recording.view', 'catalog.recording.create', 'catalog.recording.update', 'catalog.recording.share', 'catalog.artist_profile.view', 'catalog.artist_profile.create', 'catalog.artist_profile.update', 'catalog.artist_profile.share'];

    public function up(): void
    {
        Schema::table('contributor_roles', function (Blueprint $t) {
            $t->string('context', 20)->default('work');
            $t->unique(['id', 'context']);
        });
        DB::statement("ALTER TABLE contributor_roles ADD CONSTRAINT contributor_context CHECK (context IN ('work','recording'))");
        foreach (['performer' => 'Intérprete', 'producer' => 'Productor/a', 'remixer' => 'Remixer', 'engineer' => 'Ingeniero/a de grabación'] as $code => $name) {
            DB::table('contributor_roles')->insert(['id' => (string) Str::uuid(), 'code' => $code, 'name' => $name, 'context' => 'recording']);
        }
        Schema::table('work_contributors', function (Blueprint $t) {
            $t->string('role_context', 20)->default('work');
            $t->foreign(['contributor_role_id', 'role_context'], 'work_credit_role_context')->references(['id', 'context'])->on('contributor_roles')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE work_contributors ADD CONSTRAINT work_credit_context CHECK (role_context = 'work')");
        Schema::create('artist_profiles', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->string('name');
            $t->string('kind', 20);
            $t->jsonb('aliases')->default('[]');
            $t->text('bio')->nullable();
            $t->string('status', 20)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $t->timestampsTz();
            $t->unique(['tenant_id', 'id']);
            $t->index(['tenant_id', 'name']);
        });
        Schema::create('artist_profile_parties', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('artist_profile_id');
            $t->uuid('tenant_party_id');
            $t->string('credited_name');
            $t->unsignedInteger('position');
            $t->foreign(['tenant_id', 'artist_profile_id'])->references(['tenant_id', 'id'])->on('artist_profiles')->restrictOnDelete();
            $t->foreign(['tenant_id', 'tenant_party_id'])->references(['tenant_id', 'id'])->on('tenant_parties')->restrictOnDelete();
            $t->unique(['tenant_id', 'artist_profile_id', 'tenant_party_id'], 'artist_member_unique');
            $t->unique(['tenant_id', 'artist_profile_id', 'position'], 'artist_member_order');
        });
        Schema::create('recordings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->string('title');
            $t->string('version_name', 120)->nullable();
            $t->unsignedBigInteger('duration_ms')->nullable();
            $t->string('isrc', 32)->nullable();
            $t->boolean('explicit')->nullable();
            $t->string('status', 20)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $t->timestampsTz();
            $t->unique(['tenant_id', 'id']);
            $t->index(['tenant_id', 'title']);
            $t->index(['tenant_id', 'isrc']);
        });
        Schema::create('recording_works', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('recording_id');
            $t->uuid('work_id');
            $t->foreign(['tenant_id', 'recording_id'])->references(['tenant_id', 'id'])->on('recordings')->restrictOnDelete();
            $t->foreign(['tenant_id', 'work_id'])->references(['tenant_id', 'id'])->on('works')->restrictOnDelete();
            $t->unique(['tenant_id', 'recording_id', 'work_id']);
        });
        Schema::create('recording_contributors', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->uuid('recording_id');
            $t->uuid('tenant_party_id');
            $t->uuid('contributor_role_id');
            $t->string('role_context', 20)->default('recording');
            $t->string('credited_name');
            $t->uuid('artist_profile_id')->nullable();
            $t->string('artist_name')->nullable();
            $t->unsignedInteger('position');
            $t->foreign(['tenant_id', 'recording_id'])->references(['tenant_id', 'id'])->on('recordings')->restrictOnDelete();
            $t->foreign(['tenant_id', 'tenant_party_id'])->references(['tenant_id', 'id'])->on('tenant_parties')->restrictOnDelete();
            $t->foreign(['tenant_id', 'artist_profile_id'])->references(['tenant_id', 'id'])->on('artist_profiles')->restrictOnDelete();
            $t->foreign(['contributor_role_id', 'role_context'], 'recording_credit_role_context')->references(['id', 'context'])->on('contributor_roles')->restrictOnDelete();
            $t->unique(['tenant_id', 'recording_id', 'tenant_party_id', 'contributor_role_id'], 'recording_credit_unique');
            $t->unique(['tenant_id', 'recording_id', 'position'], 'recording_credit_order');
        });
        foreach (['artist_profile' => 'artist_profiles', 'recording' => 'recordings'] as $singular => $parent) {
            $revision = $singular.'_revisions';
            Schema::create($revision, function (Blueprint $t) use ($singular, $parent) {
                $t->uuid('id')->primary();
                $t->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
                $t->uuid($singular.'_id');
                $t->unsignedInteger('version');
                $t->jsonb('snapshot');
                $t->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
                $t->timestampTz('recorded_at');
                $t->foreign(['tenant_id', $singular.'_id'])->references(['tenant_id', 'id'])->on($parent)->restrictOnDelete();
                $t->unique(['tenant_id', $singular.'_id', 'version'], $singular.'_revision_version');
            });
            DB::statement("ALTER TABLE {$parent} ADD CONSTRAINT {$singular}_draft CHECK (status = 'draft' AND version > 0)");
            DB::statement("ALTER TABLE {$revision} ADD CONSTRAINT {$singular}_revision_valid CHECK (version > 0)");
        }
        DB::statement("ALTER TABLE artist_profiles ADD CONSTRAINT artist_profile_valid CHECK (kind IN ('solo','group','project') AND length(trim(name)) > 0 AND jsonb_typeof(aliases) = 'array')");
        DB::statement('ALTER TABLE artist_profile_parties ADD CONSTRAINT artist_member_valid CHECK (position > 0 AND length(trim(credited_name)) > 0)');
        DB::statement('ALTER TABLE recordings ADD CONSTRAINT recording_valid CHECK (length(trim(title)) > 0 AND (duration_ms IS NULL OR duration_ms BETWEEN 0 AND 2147483647))');
        DB::statement("ALTER TABLE recording_contributors ADD CONSTRAINT recording_credit_valid CHECK (position > 0 AND role_context = 'recording' AND length(trim(credited_name)) > 0 AND ((artist_profile_id IS NULL AND artist_name IS NULL) OR (artist_profile_id IS NOT NULL AND length(trim(artist_name)) > 0)))");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_c2_revision_mutation() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN RAISE EXCEPTION 'Catalog revisions are immutable' USING ERRCODE = '23514'; END;
            $$;
            CREATE TRIGGER artist_revision_immutable BEFORE UPDATE OR DELETE ON artist_profile_revisions FOR EACH ROW EXECUTE FUNCTION reject_c2_revision_mutation();
            CREATE TRIGGER artist_revision_no_truncate BEFORE TRUNCATE ON artist_profile_revisions FOR EACH STATEMENT EXECUTE FUNCTION reject_c2_revision_mutation();
            CREATE TRIGGER recording_revision_immutable BEFORE UPDATE OR DELETE ON recording_revisions FOR EACH ROW EXECUTE FUNCTION reject_c2_revision_mutation();
            CREATE TRIGGER recording_revision_no_truncate BEFORE TRUNCATE ON recording_revisions FOR EACH STATEMENT EXECUTE FUNCTION reject_c2_revision_mutation();
            SQL);
        foreach (['resource_invitations', 'resource_grants'] as $name) {
            Schema::table($name, function (Blueprint $t) {
                foreach (['recording_id' => 'recordings', 'artist_profile_id' => 'artist_profiles'] as $column => $parent) {
                    $t->uuid($column)->nullable();
                    $t->foreign(['tenant_id', $column])->references(['tenant_id', 'id'])->on($parent)->restrictOnDelete();
                    $t->index(['tenant_id', $column]);
                }
            });
        }
        foreach (['recording_id', 'artist_profile_id'] as $column) {
            Schema::table('resource_invitations', fn (Blueprint $t) => $t->unique(['tenant_id', 'id', $column], $column.'_invitation_target'));
            Schema::table('resource_grants', fn (Blueprint $t) => $t->foreign(['tenant_id', 'invitation_id', $column], $column.'_grant_invitation')->references(['tenant_id', 'id', $column])->on('resource_invitations')->restrictOnDelete());
        }
        $this->constraints(true);
        foreach (self::CAPABILITIES as $code) {
            DB::table('permissions')->insertOrIgnore(['id' => (string) Str::uuid(), 'code' => $code]);
        }
        $permissions = DB::table('permissions')->whereIn('code', self::CAPABILITIES)->pluck('id');
        // Bounded owner-bundle upgrade; pause writers/workers. Preserve existing grant epochs.
        DB::table('roles')->where('system_kind', 'owner')->orderBy('id')->each(function ($role) use ($permissions) {
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $permission, 'is_delegable' => true]);
            }
            DB::table('audit_events')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $role->tenant_id, 'actor_type' => 'migration', 'actor_id' => null, 'action' => 'access.recordings_artists.upgraded', 'resource_type' => 'role', 'resource_id' => $role->id, 'occurred_at' => now(), 'changes' => json_encode(['source' => '2026_12_07_000001', 'capabilities' => self::CAPABILITIES], JSON_THROW_ON_ERROR)]);
        });
    }

    private function constraints(bool $c2): void
    {
        $targets = 'document_version_id,work_id'.($c2 ? ',recording_id,artist_profile_id' : '');
        $cases = "(document_version_id IS NOT NULL AND ((capability = 'documents.view' AND projection = 'metadata') OR (capability = 'documents.download' AND projection = 'file'))) OR (work_id IS NOT NULL AND ((capability = 'catalog.work.view' AND projection IN ('summary','credits')) OR (capability = 'catalog.work.update' AND projection = 'editor')))";
        $purpose = "(purpose = 'document_version_access' AND document_version_id IS NOT NULL) OR (purpose = 'work_access' AND work_id IS NOT NULL)";
        if ($c2) {
            foreach (['recording', 'artist_profile'] as $kind) {
                $cases .= " OR ({$kind}_id IS NOT NULL AND ((capability = 'catalog.{$kind}.view' AND projection IN ('summary','credits')) OR (capability = 'catalog.{$kind}.update' AND projection = 'editor')))";
                $purpose .= " OR (purpose = '{$kind}_access' AND {$kind}_id IS NOT NULL)";
            }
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
        if (DB::table('recordings')->exists() || DB::table('artist_profiles')->exists() || DB::table('audit_events')->where('action', 'access.recordings_artists.upgraded')->exists()
            || DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->whereIn('permission_id', $permissions)->whereNull('roles.system_kind')->exists()
            || collect(self::CAPABILITIES)->contains(fn ($code) => DB::table('team_invitation_roles')->whereJsonContains('snapshot->permissions', [['code' => $code]])->exists())) {
            throw new RuntimeException('Catalog history must be preserved; use a forward migration.');
        }
        $this->constraints(false);
        foreach (['recording_id', 'artist_profile_id'] as $column) {
            Schema::table('resource_grants', fn (Blueprint $t) => $t->dropForeign($column.'_grant_invitation'));
            Schema::table('resource_invitations', fn (Blueprint $t) => $t->dropUnique($column.'_invitation_target'));
        }
        foreach (['resource_grants', 'resource_invitations'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                foreach (['recording_id', 'artist_profile_id'] as $column) {
                    $t->dropForeign(['tenant_id', $column]);
                    $t->dropColumn($column);
                }
            });
        }
        Schema::drop('recording_revisions');
        Schema::drop('artist_profile_revisions');
        DB::statement('DROP FUNCTION reject_c2_revision_mutation()');
        Schema::drop('recording_contributors');
        Schema::drop('recording_works');
        Schema::drop('recordings');
        Schema::drop('artist_profile_parties');
        Schema::drop('artist_profiles');
        Schema::table('work_contributors', function (Blueprint $t) {
            $t->dropForeign('work_credit_role_context');
            $t->dropColumn('role_context');
        });
        DB::table('contributor_roles')->where('context', 'recording')->delete();
        Schema::table('contributor_roles', function (Blueprint $t) {
            $t->dropUnique(['id', 'context']);
            $t->dropColumn('context');
        });
        DB::table('role_permissions')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
    }
};
