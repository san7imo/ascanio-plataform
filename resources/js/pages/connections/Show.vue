<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ConnectionDetails from '@/components/ConnectionDetails.vue';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { connectionUi, connectionTitle } from '@/lib/connections';
import type {
    ConnectionKind,
    ConnectionRecord,
    ConnectionRevision,
} from '@/types/connection';
import type { Paginated, Workspace } from '@/types/workspace';
const props = defineProps<{
    connectionKind: ConnectionKind;
    workspace: Workspace;
    record: ConnectionRecord;
    revisions: Paginated<ConnectionRevision>;
}>();
const ui = computed(() => connectionUi(props.connectionKind));
</script>
<template>
    <Head :title="connectionTitle(record)" /><AppLayout
        :breadcrumbs="[
            { title: ui.label, href: ui.routes.index(workspace.id).url },
        ]"
    >
        <article class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold break-words">
                {{ connectionTitle(record) }}
            </h1>
            <p>Borrador provisional · Revisión {{ record.version }}</p>
            <p class="text-sm text-muted-foreground">
                La información expresa lo declarado en este espacio. La vigencia
                y los documentos vinculados no certifican facultades legales ni
                crean permisos de aplicación.
            </p>
            <Link
                v-if="record.can_update"
                :href="ui.routes.edit([workspace.id, record.id])"
                class="underline"
                >Editar {{ ui.singular }}</Link
            >
            <ConnectionDetails
                :connection-kind="connectionKind"
                :record="record"
                :workspace-id="workspace.id"
            />
            <p v-if="!record.can_view_evidence" class="text-sm">
                Consultar evidencia requiere acceso independiente a Documents.
            </p>
            <section class="grid gap-3">
                <h2 class="text-lg font-semibold">Historial de revisiones</h2>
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
                        <p class="font-medium break-words">
                            {{ connectionTitle(r.snapshot) }}
                        </p>
                        <ConnectionDetails
                            :connection-kind="connectionKind"
                            :record="r.snapshot"
                            :workspace-id="workspace.id"
                        />
                    </div>
                </details>
                <WorkspacePagination v-bind="revisions" />
            </section>
            <Link :href="ui.routes.index(workspace.id)" class="underline"
                >Volver a {{ ui.label.toLowerCase() }}</Link
            >
        </article>
    </AppLayout>
</template>
