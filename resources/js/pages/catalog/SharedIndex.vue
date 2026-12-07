<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { catalogUi } from '@/lib/catalog';
import type { CatalogKind } from '@/types/catalog';
import type { Paginated } from '@/types/workspace';
const props = defineProps<{
    catalogKind: CatalogKind;
    records: Paginated<{
        id: string;
        display_name: string;
        projection: string;
    }>;
    search: string;
}>();
const ui = computed(() => catalogUi(props.catalogKind));
const term = ref(props.search);
watch(
    () => [props.catalogKind, props.search],
    () => (term.value = props.search),
);
</script>
<template>
    <Head :title="`${ui.label} compartidos`" /><AppLayout
        :breadcrumbs="[{ title: ui.label, href: ui.sharedIndex }]"
        ><section class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <h1 class="text-2xl font-semibold">
                {{ ui.label }} · Accesos compartidos
            </h1>
            <p class="text-sm">
                Solo aparecen accesos vigentes a registros concretos. No te
                incorpora al equipo ni concede acceso a otros recursos.
            </p>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="
                    router.get(
                        ui.sharedIndex,
                        { search: term },
                        { preserveState: true, replace: true },
                    )
                "
            >
                <div class="grid flex-1 gap-2">
                    <Label for="search">Buscar por nombre o título</Label
                    ><Input id="search" v-model="term" maxlength="120" />
                </div>
                <Button variant="secondary">Buscar</Button>
            </form>
            <p>{{ records.total }} accesos vigentes</p>
            <ul class="grid gap-3">
                <li
                    v-for="record in records.data"
                    :key="record.id"
                    class="rounded-lg border p-4"
                >
                    <Link
                        :href="ui.sharedShow(record.id)"
                        class="break-words underline"
                        >{{ record.display_name }}</Link
                    >
                </li>
            </ul>
            <p v-if="!records.data.length">
                No hay accesos que coincidan con esta búsqueda.
            </p>
            <WorkspacePagination v-bind="records" /></section
    ></AppLayout>
</template>
