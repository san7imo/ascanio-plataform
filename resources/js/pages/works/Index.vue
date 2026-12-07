<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { create, index, show } from '@/routes/works';
import type { WorkSummary } from '@/types/work';
import type { Paginated, Workspace } from '@/types/workspace';
const props = defineProps<{
    workspace: Workspace;
    works: Paginated<WorkSummary>;
    search: string;
    canCreate: boolean;
}>();
const term = ref(props.search);
watch(
    () => [props.workspace.id, props.search],
    () => (term.value = props.search),
);
const search = () =>
    router.get(
        index(props.workspace.id).url,
        { search: term.value },
        { preserveState: true, replace: true },
    );
</script>
<template>
    <Head :title="`Obras · ${workspace.name}`" />
    <AppLayout :breadcrumbs="[{ title: 'Obras', href: index(workspace.id) }]">
        <section class="grid max-w-4xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold">Obras de composición</h1>
                    <p class="text-sm text-muted-foreground">
                        {{ workspace.name }}
                    </p>
                </div>
                <Button v-if="canCreate" as-child
                    ><Link :href="create(workspace.id)"
                        >Crear obra</Link
                    ></Button
                >
            </div>
            <p class="text-sm text-muted-foreground">
                Registra composiciones con o sin grabación. Los créditos no
                asignan porcentajes ni titularidad musical.
            </p>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="search"
            >
                <div class="grid flex-1 gap-2">
                    <Label for="search">Buscar por título</Label
                    ><Input id="search" v-model="term" maxlength="120" />
                </div>
                <Button variant="secondary">Buscar</Button>
            </form>
            <p class="text-sm">
                {{ works.total }} obras accesibles en este espacio
            </p>
            <ul v-if="works.data.length" class="grid gap-3">
                <li
                    v-for="work in works.data"
                    :key="work.id"
                    class="grid gap-2 rounded-lg border p-4"
                >
                    <Link
                        class="font-medium break-words underline"
                        :href="show([workspace.id, work.id])"
                        >{{ work.title }}</Link
                    >
                    <p class="text-sm text-muted-foreground">
                        Borrador · Versión {{ work.version }} ·
                        {{ work.iswc || 'ISWC no declarado' }}
                    </p>
                </li>
            </ul>
            <p v-else class="rounded-lg border border-dashed p-6">
                No hay obras que coincidan con esta búsqueda.
            </p>
            <WorkspacePagination v-bind="works" />
        </section>
    </AppLayout>
</template>
