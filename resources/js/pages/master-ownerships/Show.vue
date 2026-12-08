<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import OwnershipDetails from '@/components/OwnershipDetails.vue';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { ownershipStates } from '@/lib/ownerships';
import { edit, index } from '@/routes/master-ownerships';
import type {
    MasterOwnershipRecord,
    MasterOwnershipRevision,
} from '@/types/ownership';
import type { Workspace, Paginated } from '@/types/workspace';
defineProps<{
    workspace: Workspace;
    record: MasterOwnershipRecord;
    revisions: Paginated<MasterOwnershipRevision>;
}>();
</script>
<template>
    <Head :title="record.recording_title" /><AppLayout
        :breadcrumbs="[
            {
                title: 'Titularidad de masters',
                href: index(workspace.id).url,
            },
        ]"
    >
        <article class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold break-words">
                {{ record.recording_title }}
            </h1>
            <p>
                {{ ownershipStates[record.status] }} · Revisión
                {{ record.version }}
            </p>
            <p class="text-sm text-muted-foreground">
                Borrador privado sobre el total de este master (100%). La
                revisión documental y la activación aún no están disponibles. Un
                total del 100% por sí solo no acredita titularidad legal.
            </p>
            <Link
                v-if="record.can_update"
                :href="edit([workspace.id, record.id])"
                class="underline"
                >Editar borrador</Link
            >
            <p class="text-sm">
                Referencia capturada: revisión {{ record.recording_version }} de
                la grabación. No requiere audio ni composición vinculada.
            </p>
            <OwnershipDetails :snapshot="record" :workspace-id="workspace.id" />
            <section class="grid gap-3">
                <h2 class="text-lg font-semibold">
                    Historial inmutable de preparación
                </h2>
                <details
                    v-for="r in revisions.data"
                    :key="r.version"
                    class="min-w-0 rounded-lg border p-4"
                >
                    <summary>
                        Revisión {{ r.version }} · {{ r.recorded_at }} ({{
                            workspace.timezone
                        }})
                    </summary>
                    <div class="mt-4 grid gap-4">
                        <OwnershipDetails
                            :snapshot="r.snapshot"
                            :workspace-id="workspace.id"
                        />
                        <p class="text-xs break-all">
                            SHA-256 del contenido: {{ r.payload_sha256 }}
                        </p>
                    </div>
                </details>
                <WorkspacePagination v-bind="revisions" />
            </section>
            <Link :href="index(workspace.id)" class="underline"
                >Volver a titularidad de masters</Link
            >
        </article>
    </AppLayout>
</template>
