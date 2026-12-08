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
import { index, create, show } from '@/routes/master-ownerships';
import type { MasterOwnershipRecord } from '@/types/ownership';
import type { Workspace, Paginated } from '@/types/workspace';
const props = defineProps<{
    workspace: Workspace;
    records: Paginated<
        Pick<
            MasterOwnershipRecord,
            'id' | 'recording_title' | 'version' | 'status'
        >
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
    <Head title="Titularidad de masters" /><AppLayout
        :breadcrumbs="[
            {
                title: 'Titularidad de masters',
                href: index(workspace.id).url,
            },
        ]"
    >
        <section class="grid max-w-4xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <div class="flex flex-wrap items-start justify-between gap-4">
                <h1 class="text-2xl font-semibold">Titularidad de masters</h1>
                <Button v-if="canCreate" as-child
                    ><Link :href="create(workspace.id)"
                        >Crear borrador</Link
                    ></Button
                >
            </div>
            <p class="text-sm text-muted-foreground">
                Distribuciones privadas declaradas sobre el total de un master.
                Los créditos musicales no asignan titularidad. La revisión
                interna requiere otro operador autorizado; la activación es una
                operación separada.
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
                        >Buscar por título capturado de la grabación</Label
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
                        >{{ r.recording_title }}</Link
                    >
                    <p class="text-sm">
                        {{ ownershipStates[r.status] }} · Titularidad general ·
                        Revisión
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
