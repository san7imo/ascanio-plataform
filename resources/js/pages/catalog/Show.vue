<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import CatalogDetails from '@/components/CatalogDetails.vue';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { catalogUi } from '@/lib/catalog';
import type {
    CatalogKind,
    CatalogRecord,
    CatalogRevision,
} from '@/types/catalog';
import type { Paginated, Workspace } from '@/types/workspace';
const props = defineProps<{
    workspace: Workspace;
    catalogKind: CatalogKind;
    record: CatalogRecord;
    revisions: Paginated<CatalogRevision> | null;
}>();
const ui = computed(() => catalogUi(props.catalogKind));
</script>
<template>
    <Head :title="record.title || record.name" /><AppLayout
        :breadcrumbs="[{ title: ui.label, href: ui.index(workspace.id) }]"
        ><article class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <h1 class="text-2xl font-semibold break-words">
                {{ record.title || record.name }}
            </h1>
            <p class="text-sm">Borrador · Revisión {{ record.version }}</p>
            <nav class="flex flex-wrap gap-4">
                <Link
                    v-if="record.can_update"
                    :href="ui.edit(workspace.id, record.id)"
                    class="underline"
                    >Editar {{ ui.singular }}</Link
                ><Link
                    v-if="record.can_share"
                    :href="ui.sharing(workspace.id, record.id)"
                    class="underline"
                    >Compartir acceso</Link
                >
            </nav>
            <CatalogDetails
                :catalog-kind="catalogKind"
                :record="record"
                :workspace-id="workspace.id"
            />
            <p class="text-sm text-muted-foreground">
                Los vínculos y créditos no asignan titularidad, porcentajes ni
                representación y no conceden acceso a otros registros.
            </p>
            <section v-if="revisions" class="grid gap-3">
                <h2 class="text-lg font-semibold">Historial de revisiones</h2>
                <details
                    v-for="revision in revisions.data"
                    :key="revision.version"
                    class="min-w-0 rounded-md border p-3"
                >
                    <summary>
                        Revisión {{ revision.version }} ·
                        {{ revision.recorded_at }} ({{ workspace.timezone }})
                    </summary>
                    <div class="mt-4 grid gap-3 text-sm">
                        <p class="font-medium break-words">
                            {{
                                revision.snapshot.title ||
                                revision.snapshot.name
                            }}
                        </p>
                        <CatalogDetails
                            :catalog-kind="catalogKind"
                            :record="revision.snapshot"
                        />
                    </div>
                </details>
                <WorkspacePagination v-bind="revisions" />
            </section></article
    ></AppLayout>
</template>
