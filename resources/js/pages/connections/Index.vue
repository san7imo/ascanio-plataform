<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { connectionUi, connectionTitle } from '@/lib/connections';
import type { ConnectionKind, ConnectionRecord } from '@/types/connection';
import type { Paginated, Workspace } from '@/types/workspace';
const props = defineProps<{
    connectionKind: ConnectionKind;
    workspace: Workspace;
    records: Paginated<ConnectionRecord>;
    search: string;
    canCreate: boolean;
}>();
const ui = computed(() => connectionUi(props.connectionKind));
const term = ref(props.search);
watch(
    () => [props.workspace.id, props.connectionKind, props.search],
    () => (term.value = props.search),
);
</script>
<template>
    <Head :title="ui.label" /><AppLayout
        :breadcrumbs="[
            { title: ui.label, href: ui.routes.index(workspace.id).url },
        ]"
    >
        <section class="grid max-w-4xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <div class="flex flex-wrap items-start justify-between gap-4">
                <h1 class="text-2xl font-semibold">{{ ui.label }}</h1>
                <Button v-if="canCreate" as-child
                    ><Link :href="ui.routes.create(workspace.id)"
                        >Crear {{ ui.singular }}</Link
                    ></Button
                >
            </div>
            <p class="text-sm text-muted-foreground">
                Declaraciones privadas y provisionales de {{ workspace.name }}.
                No acreditan representación, afiliación o derechos ni conceden
                acceso a otros registros.
            </p>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="
                    router.get(
                        ui.routes.index(workspace.id).url,
                        { search: term },
                        { preserveState: true, replace: true },
                    )
                "
            >
                <div class="grid min-w-0 flex-1 gap-2">
                    <Label for="search">Buscar por nombres declarados</Label
                    ><Input id="search" v-model="term" maxlength="120" />
                </div>
                <Button variant="secondary">Buscar</Button>
            </form>
            <p>{{ records.total }} registros accesibles</p>
            <ul class="grid gap-3">
                <li
                    v-for="r in records.data"
                    :key="r.id"
                    class="grid gap-2 rounded-lg border p-4"
                >
                    <Link
                        :href="ui.routes.show([workspace.id, r.id])"
                        class="font-medium break-words underline"
                        >{{ connectionTitle(r) }}</Link
                    >
                    <p class="text-sm">Borrador · Revisión {{ r.version }}</p>
                </li>
            </ul>
            <p
                v-if="!records.data.length"
                class="rounded-lg border border-dashed p-6"
            >
                No hay registros que coincidan con esta búsqueda.
            </p>
            <WorkspacePagination v-bind="records" />
        </section>
    </AppLayout>
</template>
