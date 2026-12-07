<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspaceNav from '@/components/WorkspaceNav.vue';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { catalogUi, profileKindLabels } from '@/lib/catalog';
import type { CatalogKind, CatalogRecord } from '@/types/catalog';
import type { Paginated, Workspace } from '@/types/workspace';
const props = defineProps<{
    workspace: Workspace;
    catalogKind: CatalogKind;
    records: Paginated<CatalogRecord>;
    search: string;
    canCreate: boolean;
}>();
const ui = computed(() => catalogUi(props.catalogKind));
const term = ref(props.search);
watch(
    () => [props.workspace.id, props.catalogKind, props.search],
    () => (term.value = props.search),
);
</script>
<template>
    <Head :title="`${ui.label} · ${workspace.name}`" /><AppLayout
        :breadcrumbs="[{ title: ui.label, href: ui.index(workspace.id) }]"
        ><section class="grid max-w-4xl gap-6 p-4 sm:p-6">
            <WorkspaceNav :workspace="workspace" />
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold">{{ ui.label }}</h1>
                    <p class="text-sm text-muted-foreground">
                        {{ workspace.name }}
                    </p>
                </div>
                <Button v-if="canCreate" as-child
                    ><Link :href="ui.create(workspace.id)"
                        >Crear {{ ui.singular }}</Link
                    ></Button
                >
            </div>
            <p class="text-sm text-muted-foreground">
                {{
                    catalogKind === 'release'
                        ? 'Organiza grabaciones por disco y pista. El borrador no publica música ni asigna derechos.'
                        : catalogKind === 'recording'
                          ? 'Una grabación es distinta de la composición. Puedes vincular varias obras sin asignar derechos.'
                          : 'Registra solistas, grupos y proyectos. Sus integrantes no reciben acceso a la plataforma por figurar en el perfil.'
                }}
            </p>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="
                    router.get(
                        ui.index(workspace.id),
                        { search: term },
                        { preserveState: true, replace: true },
                    )
                "
            >
                <div class="grid flex-1 gap-2">
                    <Label for="search">{{
                        catalogKind !== 'artist_profile'
                            ? 'Buscar por título'
                            : 'Buscar por nombre'
                    }}</Label
                    ><Input id="search" v-model="term" maxlength="120" />
                </div>
                <Button variant="secondary">Buscar</Button>
            </form>
            <p class="text-sm">
                {{ records.total }} registros accesibles en este espacio
            </p>
            <ul v-if="records.data.length" class="grid gap-3">
                <li
                    v-for="r in records.data"
                    :key="r.id"
                    class="grid gap-2 rounded-lg border p-4"
                >
                    <Link
                        :href="ui.show(workspace.id, r.id)"
                        class="font-medium break-words underline"
                        >{{ r.title || r.name }}</Link
                    >
                    <p class="text-sm text-muted-foreground">
                        Borrador · Revisión {{ r.version }} ·
                        {{
                            catalogKind === 'release'
                                ? r.upc || 'UPC no declarado'
                                : catalogKind === 'recording'
                                  ? r.isrc || 'ISRC no declarado'
                                  : profileKindLabels[r.kind || '']
                        }}
                    </p>
                </li>
            </ul>
            <p v-else class="rounded-lg border border-dashed p-6">
                No hay registros que coincidan con esta búsqueda.
            </p>
            <WorkspacePagination v-bind="records" /></section
    ></AppLayout>
</template>
