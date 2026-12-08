<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AdministrationDetails from '@/components/AdministrationDetails.vue';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { edit, index } from '@/routes/composition-administrations';
import type {
    AdministrationRecord,
    AdministrationRevision,
} from '@/types/administration';
import type { Workspace, Paginated } from '@/types/workspace';
defineProps<{
    workspace: Workspace;
    record: AdministrationRecord;
    revisions: Paginated<AdministrationRevision>;
}>();
</script>
<template>
    <Head :title="record.work_title" /><AppLayout
        :breadcrumbs="[
            {
                title: 'Administración de composiciones',
                href: index(workspace.id).url,
            },
        ]"
    >
        <article class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold break-words">
                {{ record.work_title }}
            </h1>
            <p>Borrador de administración · Revisión {{ record.version }}</p>
            <p class="text-sm text-muted-foreground">
                El porcentaje se expresa sobre el interés del mandante. La
                titularidad permanece intacta; el equivalente calculado no es un
                fee ni otra cuota editable. Este borrador no confirma ni activa
                el mandato.
            </p>
            <Link
                v-if="record.can_update"
                :href="edit([workspace.id, record.id])"
                class="underline"
                >Editar borrador</Link
            >
            <AdministrationDetails
                :snapshot="record"
                :workspace-id="workspace.id"
            />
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
                        <AdministrationDetails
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
                >Volver a administración de composiciones</Link
            >
        </article>
    </AppLayout>
</template>
