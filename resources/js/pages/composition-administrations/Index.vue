<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { ownershipStates } from '@/lib/ownerships';
import { index, create, show } from '@/routes/composition-administrations';
import type { AdministrationRecord } from '@/types/administration';
import type { Workspace, Paginated } from '@/types/workspace';
const props = defineProps<{
    workspace: Workspace;
    records: Paginated<
        Pick<AdministrationRecord, 'id' | 'work_title' | 'version' | 'status'>
    >;
    search: string;
    canCreate: boolean;
}>();
const term = ref(props.search);
watch(
    () => [props.workspace.id, props.search],
    () => (term.value = props.search),
);
</script>
<template>
    <Head title="Administración de composiciones" /><AppLayout
        :breadcrumbs="[
            {
                title: 'Administración de composiciones',
                href: index(workspace.id).url,
            },
        ]"
    >
        <section class="grid max-w-4xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <div class="flex flex-wrap items-start justify-between gap-4">
                <h1 class="text-2xl font-semibold">
                    Administración de composiciones
                </h1>
                <Button v-if="canCreate" as-child
                    ><Link :href="create(workspace.id)"
                        >Crear borrador</Link
                    ></Button
                >
            </div>
            <p class="text-sm text-muted-foreground">
                Mandatos sobre una participación exacta de titularidad. El
                porcentaje administrado no cambia la propiedad ni representa un
                fee. Confirmación interna y activación son pasos separados, con
                revisión independiente y evidencia exacta.
            </p>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="
                    router.get(
                        index(workspace.id).url,
                        { search: term },
                        { preserveState: true, replace: true },
                    )
                "
            >
                <div class="grid min-w-0 flex-1 gap-2">
                    <Label for="search"
                        >Buscar por título capturado de la composición</Label
                    ><Input id="search" v-model="term" maxlength="120" />
                </div>
                <Button variant="secondary">Buscar</Button>
            </form>
            <p>{{ records.total }} expedientes accesibles</p>
            <ul class="grid gap-3">
                <li
                    v-for="r in records.data"
                    :key="r.id"
                    class="grid gap-2 rounded-lg border p-4"
                >
                    <Link
                        :href="show([workspace.id, r.id])"
                        class="font-medium break-words underline"
                        >{{ r.work_title }}</Link
                    >
                    <p class="text-sm">
                        {{ ownershipStates[r.status] }} · Administración general
                        · Revisión
                        {{ r.version }}
                    </p>
                </li>
            </ul>
            <p
                v-if="!records.data.length"
                class="rounded-lg border border-dashed p-6"
            >
                No hay expedientes que coincidan con esta búsqueda.
            </p>
            <WorkspacePagination v-bind="records" />
        </section>
    </AppLayout>
</template>
