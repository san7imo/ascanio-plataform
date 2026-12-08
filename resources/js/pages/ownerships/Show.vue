<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import OwnershipDetails from '@/components/OwnershipDetails.vue';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { edit, index } from '@/routes/composition-ownerships';
import type { OwnershipRecord, OwnershipRevision } from '@/types/ownership';
import type { Workspace, Paginated } from '@/types/workspace';
defineProps<{
    workspace: Workspace;
    record: OwnershipRecord;
    revisions: Paginated<OwnershipRevision>;
}>();
</script>
<template>
    <Head :title="record.work_title" /><AppLayout
        :breadcrumbs="[
            {
                title: 'Titularidad de composiciones',
                href: index(workspace.id).url,
            },
        ]"
    >
        <article class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold break-words">
                {{ record.work_title }}
            </h1>
            <p>
                Borrador de titularidad general · Revisión {{ record.version }}
            </p>
            <p class="text-sm text-muted-foreground">
                Esta declaración todavía no está confirmada ni activa. La
                revisión interna con una persona distinta y la activación se
                incorporarán en la siguiente entrega. Un total del 100% por sí
                solo no acredita titularidad legal.
            </p>
            <Link
                v-if="record.can_update"
                :href="edit([workspace.id, record.id])"
                class="underline"
                >Editar borrador</Link
            >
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
                >Volver a titularidad de composiciones</Link
            >
        </article>
    </AppLayout>
</template>
