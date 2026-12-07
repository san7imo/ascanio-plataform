<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import WorkspacePagination from '@/components/WorkspacePagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { index, show } from '@/routes/shared-works';
import type { Paginated } from '@/types/workspace';
const props = defineProps<{
    works: Paginated<{ id: string; title: string; projection: string }>;
    search: string;
}>();
const term = ref(props.search);
watch(
    () => props.search,
    (s) => (term.value = s),
);
</script>
<template>
    <Head title="Obras compartidas" /><AppLayout
        :breadcrumbs="[{ title: 'Obras compartidas', href: index() }]"
        ><section class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <h1 class="text-2xl font-semibold">Obras compartidas conmigo</h1>
            <p class="text-sm">
                Solo aparecen accesos vigentes a obras concretas. Aceptar una
                invitación no te incorpora al equipo del espacio de origen.
            </p>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="
                    router.get(
                        index().url,
                        { search: term },
                        { replace: true, preserveState: true },
                    )
                "
            >
                <div class="grid flex-1 gap-2">
                    <Label for="search">Buscar por título</Label
                    ><Input id="search" v-model="term" maxlength="120" />
                </div>
                <Button variant="secondary">Buscar</Button>
            </form>
            <p>{{ works.total }} accesos vigentes</p>
            <ul class="grid gap-3">
                <li
                    v-for="work in works.data"
                    :key="work.id"
                    class="rounded-lg border p-4"
                >
                    <Link :href="show(work.id)" class="underline">{{
                        work.title
                    }}</Link>
                </li>
            </ul>
            <p v-if="!works.data.length">
                No hay obras compartidas que coincidan con esta búsqueda.
            </p>
            <WorkspacePagination v-bind="works" /></section
    ></AppLayout>
</template>
