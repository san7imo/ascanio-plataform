<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import CatalogDetails from '@/components/CatalogDetails.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { catalogUi } from '@/lib/catalog';
import type { CatalogKind, CatalogRecord } from '@/types/catalog';
const props = defineProps<{
    catalogKind: CatalogKind;
    record: Omit<CatalogRecord, 'id'>;
    source: { name: string; expires_at: string; timezone: string };
}>();
const ui = computed(() => catalogUi(props.catalogKind));
</script>
<template>
    <Head :title="record.title || record.name" /><AppLayout
        :breadcrumbs="[{ title: ui.label, href: ui.sharedIndex }]"
        ><article class="grid max-w-3xl gap-6 p-4 sm:p-6">
            <h1 class="text-2xl font-semibold break-words">
                {{ record.title || record.name }}
            </h1>
            <p>
                Compartido desde {{ source.name }} · Vence
                {{ source.expires_at }} ({{ source.timezone }})
            </p>
            <p class="text-sm">
                Borrador actual · Revisión {{ record.version }}. Su contenido
                puede cambiar mientras el acceso esté vigente.
            </p>
            <CatalogDetails :catalog-kind="catalogKind" :record="record" />
            <p v-if="record.projection === 'editor'" class="text-sm">
                Para editar, abre este registro desde tu membership del espacio
                custodio y mantén capacidad de edición y acceso vigentes. Este
                portal es de consulta.
            </p>
            <p class="text-sm text-muted-foreground">
                Este acceso no incluye historial, contactos privados, documentos
                ni recursos relacionados. Los créditos e integrantes no
                acreditan titularidad ni representación.
            </p>
            <Link :href="ui.sharedIndex" class="underline"
                >Volver a accesos compartidos</Link
            >
        </article></AppLayout
    >
</template>
